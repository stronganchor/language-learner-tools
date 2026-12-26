<?php
declare(strict_types=1);

final class ZipaGamesTest extends LL_Tools_TestCase
{
    public function test_configured_joined_answer_credits_only_active_cards(): void
    {
        $cards = [
            11 => $this->card(11, 'Mula', 'mula'),
            12 => $this->card(12, 'Sina', 'sina'),
            13 => $this->card(13, 'Tela', 'tela'),
        ];
        $profile = [
            'roundedVowels' => ['u', 'wi'],
            'roundedVowelOnsets' => 'm',
            'displayRules' => ['phones' => ['m' => 'm', 'ʷ' => 'w', 'i' => 'i', 'l' => 'l',
                'a' => 'a', 's' => 's', 'n' => 'n']],
        ];

        $answer = ll_tools_zipa_score(10, 'mʷilasina', $cards, [11, 12, 13], 0, $profile);
        $this->assertSame([11, 12], array_column($answer['matches'], 'word_id'));
        $this->assertSame(['right', 'right'], array_column($answer['matches'], 'bucket'));
        $this->assertSame('Mula Sina', $answer['display_transcript_text']);

        $answer = ll_tools_zipa_score(10, 'mʷilasina', $cards, [12, 13], 0, $profile);
        $this->assertSame([12], array_column($answer['matches'], 'word_id'));

        $profile['roundedVowels'] = [];
        $answer = ll_tools_zipa_score(10, 'mʷilasina', $cards, [11, 12, 13], 0, $profile);
        $this->assertSame([12], array_column($answer['matches'], 'word_id'));
    }

    public function test_an_exact_answer_to_a_different_card_blocks_a_close_guess(): void
    {
        $cards = [
            21 => $this->card(21, 'Tola', 'tola'),
            22 => $this->card(22, 'Dola', 'dola'),
        ];
        $profile = [
            'closeForms' => [21 => ['target' => 'tola', 'heard' => ['dola']]],
        ];

        $exact = ll_tools_zipa_score(10, 'dola', $cards, [21], 0, $profile);
        $this->assertFalse($exact['matched']);
        $this->assertSame('inactive_card', $exact['reason']);

        unset($cards[22]);
        $close = ll_tools_zipa_score(10, 'dola', $cards, [21], 0, $profile);
        $this->assertSame(21, $close['word_id']);
        $this->assertSame('close', $close['bucket']);

        $cards[23] = $this->card(23, 'Sina', 'sina');
        $joined = ll_tools_zipa_score(10, 'dolasina', $cards, [21, 23], 0, $profile);
        $this->assertSame(['close', 'right'], array_column($joined['matches'], 'bucket'));
        $this->assertSame(['', 'Sina'], array_column($joined['matches'], 'display_transcript_text'));
        $this->assertSame('Tola Sina', $joined['display_transcript_text']);
    }

    public function test_practice_reports_expected_word_similarity_for_an_unmatched_transcript(): void
    {
        $id = 2634;
        $cards = [$id => $this->card($id, 'Cınawır', 'd̪͡ʒɨnawɨɾ')];
        $profile = [
            'ignorableIpaMarks' => ['̪'],
            'displayRules' => ['clusters' => [['d͡ʒ', 'c']],
                'phones' => ['ʒ' => 'j', 'ɨ' => 'ı', 'n' => 'n', 'a' => 'a', 'w' => 'w', 'z' => 'z', 'ɾ' => 'r']],
        ];

        $close = ll_tools_zipa_score(10, 'ʒɨnawɨɾ', $cards, [$id], $id, $profile);
        $this->assertTrue($close['matched']);
        $this->assertSame('close', $close['bucket']);
        $this->assertSame(85.71, $close['score']);
        $this->assertSame('Jınawır', $close['display_transcript_text']);

        $wrong = ll_tools_zipa_score(10, 'ʒɨnazɨɾ', $cards, [$id], $id, $profile);
        $this->assertFalse($wrong['matched']);
        $this->assertSame('wrong', $wrong['bucket']);
        $this->assertSame(71.43, $wrong['score']);

        $phones = ll_tools_zipa_score(10, 'ʒɨnawɨɾ', $cards, [$id], $id, ['ignorableIpaMarks' => ['̪']]);
        $this->assertSame('close', $phones['bucket']);
        $this->assertSame(85.71, $phones['score']);

        $stack = ll_tools_zipa_score(10, 'ʒɨnawɨɾ', $cards, [$id], 0, $profile);
        $this->assertFalse($stack['matched']);
        $this->assertSame(0, $stack['score']);

        $cards[55] = $this->card(55, 'Jınawır', 'ʒɨnawɨɾ');
        $different = ll_tools_zipa_score(10, 'ʒɨnawɨɾ', $cards, [$id], $id, $profile);
        $this->assertFalse($different['matched']);
        $this->assertSame('different_card', $different['reason']);
    }

    public function test_sound_similarity_uses_the_same_configured_penalties_in_both_games(): void
    {
        $cards = [
            41 => $this->card(41, 'Xabatkar', 'xabatkar'),
            42 => $this->card(42, "'Haş", 'ħaʃ'),
            43 => $this->card(43, 'Sina', 'sina'),
        ];
        $profile = [
            'soundSimilarity' => [
                'vowelPairs' => [['â', 'a'], ['â', 'e']],
                'consonantPairs' => [['k', 'q'], ['s', 'z']],
                'initialPharyngealVowels' => [['â', 'a'], ['â', 'e']],
                'vowelLetters' => 'aâei',
                'pharyngeals' => ["'h", "'"],
            ],
            'displayRules' => ['phones' => ['x' => 'x', 'a' => 'a', 'æ' => 'â', 'b' => 'b', 't' => 't',
                'k' => 'k', 'q' => 'q', 'r' => 'r', 's' => 's', 'z' => 'z', 'i' => 'i', 'n' => 'n',
                'ħ' => "'h", 'ʃ' => 'ş', 'm' => 'm']],
        ];

        foreach ([0, 41] as $asked_id) {
            $result = ll_tools_zipa_score(10, 'xæbætqar', $cards, [41], $asked_id, $profile);
            $this->assertTrue($result['matched']);
            $this->assertSame('close', $result['bucket']);
            $this->assertSame(94.38, $result['score']);
            $this->assertFalse(ll_tools_zipa_score(10, 'xæbætmar', $cards, [41], $asked_id, $profile)['matched']);
        }
        foreach ([0, 42] as $asked_id) {
            $result = ll_tools_zipa_score(10, 'ħæʃ', $cards, [42], $asked_id, $profile);
            $this->assertSame('right', $result['bucket']);
            $this->assertEquals(100, $result['score']);
        }
        foreach ([0, 43] as $asked_id) {
            $result = ll_tools_zipa_score(10, 'zina', $cards, [43], $asked_id, $profile);
            $this->assertSame('close', $result['bucket']);
            $this->assertSame(93.75, $result['score']);
        }
        $joined = ll_tools_zipa_score(10, 'sinaɬɔŋxæbætqar', $cards, [41, 43], 0, $profile);
        $this->assertSame([43, 41], array_column($joined['matches'], 'word_id'));
        $this->assertSame(['right', 'close'], array_column($joined['matches'], 'bucket'));
        $this->assertSame(94.38, $joined['matches'][1]['score']);
        $this->assertSame(['Sina', 'Xâbâtqar'], array_column($joined['matches'], 'display_transcript_text'));
        $this->assertSame(['Sina', 'Xabatkar'], array_column($joined['matches'], 'display_target_text'));
        $this->assertSame('Sina Xâbâtqar', $joined['display_transcript_text']);

        $cards[44] = $this->card(44, 'Xâbâtqar', 'xæbætqar');
        foreach ([0, 41] as $asked_id) {
            $wrong_card = ll_tools_zipa_score(10, 'xæbætqar', $cards, [41], $asked_id, $profile);
            $this->assertFalse($wrong_card['matched']);
        }
    }

    public function test_practice_grades_sound_distance_while_stack_uses_configured_close_pairs(): void
    {
        $cards = [41 => $this->card(41, 'Vor', 'vor')];
        $profile = [
            'soundSimilarity' => [
                'consonantPairs' => [['v', 'b']],
                'consonantFeatures' => [
                    'b' => [0, 'stop', true],
                    'v' => [0, 'fricative', true],
                    'f' => [0, 'fricative', false],
                    'q' => [5, 'stop', false],
                    "'h" => [6, 'fricative', false],
                ],
                'vowelFeatures' => [
                    'i' => [0, 0, false],
                    'e' => [2, 0, false],
                    'a' => [6, 2, false],
                ],
            ],
            'displayRules' => ['phones' => ['b' => 'b', 'v' => 'v', 'f' => 'f', 'q' => 'q', 'ħ' => "'h",
                'i' => 'i', 'e' => 'e', 'a' => 'a', 'o' => 'o', 'r' => 'r']],
        ];

        foreach ([0, 41] as $asked_id) {
            $result = ll_tools_zipa_score(10, 'bor', $cards, [41], $asked_id, $profile);
            $this->assertSame(41, $result['word_id']);
            $this->assertSame('close', $result['bucket']);
            $this->assertSame(91.67, $result['score']);
        }
        $bor_cards = [41 => $this->card(41, 'Bor', 'bor')];
        foreach (['for' => 83.33, 'qor' => 74.0, 'ħor' => 69.33] as $ipa => $score) {
            $practice = ll_tools_zipa_score(10, $ipa, $bor_cards, [41], 41, $profile);
            $this->assertSame($score, $practice['score'], $ipa);
            $stack = ll_tools_zipa_score(10, $ipa, $bor_cards, [41], 0, $profile);
            $this->assertFalse($stack['matched'], $ipa);
        }
        $bir_cards = [41 => $this->card(41, 'Bir', 'bir')];
        foreach (['ber' => 93.33, 'bar' => 73.33] as $ipa => $score) {
            $practice = ll_tools_zipa_score(10, $ipa, $bir_cards, [41], 41, $profile);
            $this->assertSame($score, $practice['score'], $ipa);
        }
        $cards[42] = $this->card(42, 'Bor', 'bor');
        foreach ([0, 41] as $asked_id) {
            $result = ll_tools_zipa_score(10, 'bor', $cards, [41], $asked_id, $profile);
            $this->assertFalse($result['matched']);
        }
    }

    public function test_compound_consonant_similarity_composes_with_contextual_vowels(): void
    {
        $cards = [
            51 => $this->card(51, '‘Hâş', 'ħæʃ'),
            52 => $this->card(52, 'Sina', 'sina'),
            53 => $this->card(53, 'Hêş', 'heʃ'),
        ];
        $profile = [
            'soundSimilarity' => [
                'consonantPairs' => [['h', "'h"]],
                'initialPharyngealVowels' => [['â', 'a'], ['â', 'e']],
                'vowelLetters' => 'aâei',
                'pharyngeals' => ["'h"],
            ],
            'displayRules' => ['phones' => ['ħ' => "'h", 'h' => 'h', 'a' => 'a', 'æ' => 'â', 'ɛ' => 'e', 'e' => 'ê',
                'ʃ' => 'ş', 's' => 's', 'i' => 'i', 'n' => 'n', 'm' => 'm', 'ɧ' => "'h́"]],
        ];

        foreach ([0, 51] as $asked_id) {
            foreach (['hæʃ' => 'Hâş', 'haʃ' => 'Haş', 'hɛʃ' => 'Heş'] as $ipa => $heard) {
                $result = ll_tools_zipa_score(10, $ipa, $cards, [51], $asked_id, $profile);
                $this->assertSame(51, $result['word_id']);
                $this->assertSame('close', $result['bucket']);
                $this->assertSame('sound_similarity_match', $result['reason']);
                $this->assertSame(91.67, $result['score']);
                $this->assertSame($heard, $result['display_transcript_text']);
            }
            $this->assertFalse(ll_tools_zipa_score(10, 'mæʃ', $cards, [51], $asked_id, $profile)['matched']);
            $marked = ll_tools_zipa_score(10, 'ɧæʃ', $cards, [51], $asked_id, $profile);
            $this->assertNotSame('sound_similarity_match', $marked['reason']);
        }
        foreach ([0, 53] as $asked_id) {
            $reverse = ll_tools_zipa_score(10, 'ħeʃ', $cards, [53], $asked_id, $profile);
            $this->assertSame(53, $reverse['word_id']);
            $this->assertSame('close', $reverse['bucket']);
            $this->assertSame(91.67, $reverse['score']);
        }

        $joined = ll_tools_zipa_score(10, 'sina haʃ', $cards, [51, 52], 0, $profile);
        $this->assertSame([52, 51], array_column($joined['matches'], 'word_id'));
        $this->assertSame(['right', 'close'], array_column($joined['matches'], 'bucket'));
        $this->assertSame(['Sina', 'Haş'], array_column($joined['matches'], 'display_transcript_text'));
        $this->assertSame(['Sina', '‘Hâş'], array_column($joined['matches'], 'display_target_text'));

        $unbounded = ll_tools_zipa_score(10, 'sinahaʃ', $cards, [51, 52], 0, $profile);
        $this->assertSame([52], array_column($unbounded['matches'], 'word_id'));
    }

    public function test_word_stack_credits_one_configured_doubling_in_joined_speech(): void
    {
        $cards = [
            21 => $this->card(21, 'Wela', 'wela'),
            22 => $this->card(22, 'Mina', 'mina'),
            23 => $this->card(23, 'Tao', 'tao'),
        ];
        $profile = [
            'repairableConsonants' => 'w',
            'repairableVowels' => 'e',
            'displayRules' => ['phones' => ['w' => 'w', 'ʷ' => 'w', 'e' => 'e', 'l' => 'l',
                'a' => 'a', 'm' => 'm', 'i' => 'i', 'n' => 'n', 't' => 't', 'o' => 'o']],
        ];
        foreach (['wʷelaminatao', 'wʷela mina tao', 'weelaminatao'] as $transcript) {
            $result = ll_tools_zipa_score(10, $transcript, $cards, [21, 22, 23], 0, $profile);
            $this->assertSame([21, 22, 23], array_column($result['matches'], 'word_id'), $transcript);
            $this->assertSame(['right', 'right', 'right'], array_column($result['matches'], 'bucket'), $transcript);
            $this->assertSame('Wela Mina Tao', $result['display_transcript_text'], $transcript);
        }

        $inactive = ll_tools_zipa_score(10, 'wʷelaminatao', $cards, [22, 23], 0, $profile);
        $this->assertSame([22, 23], array_column($inactive['matches'], 'word_id'));

        $cards[24] = $this->card(24, 'Wwela', 'wwela');
        $exact = ll_tools_zipa_score(10, 'wʷelaminatao', $cards, [21, 22, 23, 24], 0, $profile);
        $this->assertSame([24, 22, 23], array_column($exact['matches'], 'word_id'));

        $cards[25] = $this->card(25, 'Weela', 'weela');
        $ambiguous = ll_tools_zipa_score(10, 'wʷeelaminatao', $cards, [21, 22, 23, 24, 25], 0, $profile);
        $this->assertSame([22, 23], array_column($ambiguous['matches'], 'word_id'));
    }

    public function test_equivalent_repair_rules_count_once_in_joined_speech(): void
    {
        $matcher = new LL_Tools_Zipa_Matcher([
            'repairableConsonants' => 'w',
            'roundedVowels' => ['u', 'wu'],
            'roundedVowelOnsets' => 'w',
            'displayRules' => ['phones' => array_combine(str_split('wulamina'), str_split('wulamina'))],
        ]);
        $cards = [21 => $this->card(21, 'Wula', 'wula'), 22 => $this->card(22, 'Mina', 'mina')];
        $spans = $matcher->match_spans('wwulamina', [21 => ['wula'], 22 => ['mina']],
            [21 => 'Wula', 22 => 'Mina'], $matcher->create_display($cards), true);
        $results = array_filter(array_column($spans, 'result'));
        $this->assertSame([21, 22], array_column($results, 'word_id'));
        $this->assertSame(['right', 'right'], array_column($results, 'bucket'));
    }

    public function test_word_stack_keeps_exact_words_around_an_unrenderable_middle(): void
    {
        $cards = [
            31 => $this->card(31, 'Mula', 'mula'),
            32 => $this->card(32, 'Sina', 'sina'),
            33 => $this->card(33, 'Tela', 'tela'),
        ];
        $profile = ['displayRules' => ['phones' => ['m' => 'm', 'u' => 'u', 'l' => 'l',
            'a' => 'a', 't' => 't', 'e' => 'e']]];
        foreach (['mulaɬɔŋtela', 'mula ɬɔŋ tela'] as $transcript) {
            $result = ll_tools_zipa_score(10, $transcript, $cards, [31, 32, 33], 0, $profile);
            $this->assertSame([31, 33], array_column($result['matches'], 'word_id'));
            $this->assertSame(['right', 'right'], array_column($result['matches'], 'bucket'));
            $this->assertSame('Mula Tela', $result['display_transcript_text']);
        }

        $result = ll_tools_zipa_score(10, 'mulaɬɔŋtela', $cards, [32, 33], 0, $profile);
        $this->assertSame([33], array_column($result['matches'], 'word_id'));
        $this->assertSame('Mula Tela', $result['display_transcript_text']);
        $this->assertTrue(ll_tools_zipa_score(10, 'mulaɬɔŋtela', $cards, [31], 31, $profile)['matched']);
    }

    public function test_word_stack_can_read_confirmed_spellings_on_either_side_of_an_unknown_middle(): void
    {
        $cards = [
            31 => $this->card(31, 'Mula', 'mula'),
            32 => $this->card(32, 'Sina', 'sina'),
            33 => $this->card(33, 'Tela', 'tela'),
        ];
        $profile = ['displayRules' => ['phones' => ['m' => 'm', 'ʊ' => 'u', 'l' => 'l', 'a' => 'a',
            'n' => 'n', 'o' => 'o', 'k' => 'k', 't' => 't', 'ɛ' => 'e', 's' => 's', 'i' => 'i']]];
        $result = ll_tools_zipa_score(10, 'mʊlanokatɛla', $cards, [31, 32, 33], 0, $profile);
        $this->assertSame([31, 33], array_column($result['matches'], 'word_id'));
        $this->assertSame('Mula noka Tela', $result['display_transcript_text']);

        $result = ll_tools_zipa_score(10, 'mʊlasinatɛla', $cards, [31, 32, 33], 0, $profile);
        $this->assertSame([31, 32, 33], array_column($result['matches'], 'word_id'));
    }

    public function test_word_stack_keeps_ambiguity_local_and_protects_known_phrases(): void
    {
        $left = $this->card(31, 'Mula', 'mula');
        $left['ipaVariants'] = ['mila'];
        $right = $this->card(33, 'Tela', 'tela');
        $cases = [
            ['mulaɬɔŋmila', [31 => $left, 33 => $right], [31]],
            ['mulaɬɔŋtela', [31 => $left, 33 => $right, 34 => $this->card(34, 'Moola', 'mula')], [33]],
            ['mulastela', [31 => $this->card(31, 'Mulas', 'mulas'), 33 => $this->card(33, 'Astela', 'astela')], []],
            ['mulanoʊtela', [31 => $left, 33 => $right, 35 => $this->card(35, 'Mula No', 'mula noʊ')], [35, 33]],
        ];
        foreach ($cases as [$transcript, $cards, $expected]) {
            $result = ll_tools_zipa_score(10, $transcript, $cards, array_keys($cards), 0, []);
            $this->assertSame($expected, array_column($result['matches'] ?? [], 'word_id'), $transcript);
        }

        $phrase = ll_tools_zipa_score(10, 'mula noʊ tela', $cases[3][1], [31, 33, 35], 0, []);
        $this->assertSame([35, 33], array_column($phrase['matches'], 'word_id'));
        $inactive_phrase = ll_tools_zipa_score(10, 'ɬɔŋmulanoʊtelaɬɔŋ', $cases[3][1], [31, 33], 0, []);
        $this->assertSame([33], array_column($inactive_phrase['matches'], 'word_id'));
    }

    public function test_both_speaking_modes_normalize_a_complete_word_amid_noise_and_misplaced_spaces(): void
    {
        $cards = [41 => $this->card(41, 'Mefte', 'mɛft̪ʰɪ'), 42 => $this->card(42, 'Sir', 'siɾ')];
        $profile = [
            'inputSymbols' => ['ɪ' => 'ɨ', '▁' => ' '],
            'ignorableIpaMarks' => ['̪'],
            'ipaReplacements' => [['from' => 'ʰ', 'to' => '', 'precededBy' => ['t']]],
            'displayRules' => ['phones' => ['m' => 'm', 'ɛ' => 'e', 'f' => 'f', 't' => 't', 'ɨ' => 'ı'],
                'finalPhones' => ['ɨ' => 'e']],
        ];
        foreach (['ɬɔŋmɛftɨɬɔŋ', 'ɬɔŋ m ɛ f t̪ ʰ ɪ ɬɔŋ', 'ɬɔŋmɛf▁tɨɬɔŋ', 'ɬɔŋmɛftɛɬɔŋ'] as $ipa) {
            $stack = ll_tools_zipa_score(10, $ipa, $cards, [41, 42], 0, $profile);
            $this->assertSame([41], array_column($stack['matches'], 'word_id'), $ipa);
            $this->assertSame('Mefte', $stack['display_transcript_text']);
            $practice = ll_tools_zipa_score(10, $ipa, $cards, [41], 41, $profile);
            $this->assertSame('right', $practice['bucket'], $ipa);
        }
        $noise = ll_tools_zipa_score(10, 'ɬɔŋɬɔŋ', $cards, [41, 42], 0, $profile);
        $this->assertFalse($noise['matched']);
    }

    public function test_a_complete_repair_reserves_its_shorter_exact_substring(): void
    {
        $cards = [41 => $this->card(41, 'Cwel', 'cwel'), 42 => $this->card(42, 'Wel', 'wel')];
        $profile = ['repairableConsonants' => 'w', 'displayRules' => ['phones' => ['c' => 'c', 'w' => 'w', 'e' => 'e', 'l' => 'l']]];
        $ipa = 'ɬɔŋ c w w e l ɬɔŋ';
        $result = ll_tools_zipa_score(10, $ipa, $cards, [41, 42], 0, $profile);
        $this->assertSame([41], array_column($result['matches'], 'word_id'));
        $this->assertSame(['right'], array_column($result['matches'], 'bucket'));
        $this->assertFalse(ll_tools_zipa_score(10, $ipa, $cards, [42], 0, $profile)['matched']);
        $this->assertTrue(ll_tools_zipa_score(10, 'wel', $cards, [42], 0, $profile)['matched']);
    }

    public function test_reviewed_audio_attachment_supplies_the_speaking_reference(): void
    {
        $test_origin = static fn(): string => 'https://zipa.example.org';
        $test_upload_urls = static function (array $uploads): array {
            $uploads['baseurl'] = 'https://zipa.example.org/wp-content/uploads';
            $uploads['url'] = $uploads['baseurl'] . $uploads['subdir'];
            return $uploads;
        };
        add_filter('home_url', $test_origin);
        add_filter('upload_dir', $test_upload_urls);
        $attachment = 0;
        try {
            $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
            $category = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => 'Hayvanlar 1']);
            $word = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => 'publish',
                'post_title' => 'Gwêş',
            ]);
            wp_set_object_terms($word, [(int) $category], 'word-category');
            wp_set_object_terms($word, [(int) $wordset], 'wordset');
            $recording = self::factory()->post->create([
                'post_type' => 'word_audio',
                'post_status' => 'publish',
                'post_parent' => $word,
            ]);
            $ordinary_path = '/wp-content/uploads/ordinary-isolation.wav';
            update_post_meta($recording, 'audio_file_path', $ordinary_path);
            update_post_meta($recording, 'recording_text', 'Gwêş');
            update_post_meta($recording, 'recording_ipa', 'gʷeʃ');
            wp_set_object_terms($recording, ['isolation'], 'recording_type');

            $samples = str_repeat("\x00", 3200);
            $wav = 'RIFF' . pack('V', 36 + strlen($samples))
                . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16)
                . 'data' . pack('V', strlen($samples)) . $samples;
            $upload = wp_upload_bits('zipa-reference-' . wp_generate_uuid4() . '.wav', null, $wav);
            $this->assertEmpty($upload['error']);
            $attachment_id = wp_insert_attachment([
                'post_title' => 'Reviewed singular reference',
                'post_mime_type' => 'audio/wav',
                'post_status' => 'inherit',
            ], $upload['file'], 0, true);
            $this->assertNotWPError($attachment_id);
            $attachment = (int) $attachment_id;

            $reference = [
                'audioAttachmentId' => $attachment,
                'ipa' => 'gʷɛʃ',
                'title' => 'Gweş',
                'imageUrl' => '/wp-content/uploads/ear.jpg',
            ];
            $this->assertTrue(ll_tools_zipa_save_settings($wordset, [
                'enabled' => true,
                'audience' => 'everyone',
                'cardIds' => [$word],
                'cardReferences' => [$word => $reference],
            ]));
            $settings = ll_tools_zipa_get_settings($wordset);
            $this->assertSame($attachment, $settings['cardReferences'][$word]['audioAttachmentId']);
            $this->assertSame([
                'id' => $word,
                'title' => 'Gwêş',
                'recording_ipa' => 'gʷeʃ',
                'ipaVariants' => [],
            ], ll_tools_zipa_self_check_reference($wordset, $word, $settings));
            $this->assertNull(ll_tools_zipa_self_check_reference($wordset, $word, ['enabled' => false]));
            update_post_meta($recording, 'll_auto_transcription_review_fields', ['recording_ipa' => true]);
            $this->assertNull(ll_tools_zipa_self_check_reference($wordset, $word, $settings));
            delete_post_meta($recording, 'll_auto_transcription_review_fields');
            $outside_wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
            $this->assertNull(ll_tools_zipa_self_check_reference($outside_wordset, $word, $settings));
            foreach (['speaking-practice' => $word, 'speaking-stack' => 0] as $mode => $asked_word) {
                $cards = ll_tools_zipa_build_cards($wordset, $settings, $mode);
                $this->assertSame([$word], array_keys($cards));
                $this->assertSame('Gweş', $cards[$word]['title']);
                $this->assertSame('Gweş', $cards[$word]['label']);
                $this->assertSame('Gweş', $cards[$word]['speaking_prompt_text']);
                $this->assertSame($upload['url'], $cards[$word]['audio']);
                $answer = ll_tools_zipa_score($wordset, 'gʷɛʃ', $cards, [$word], $asked_word, []);
                $this->assertSame('right', $answer['bucket']);
                $this->assertSame('Gweş', $answer['display_target_text']);
                $this->assertSame($upload['url'], $answer['best_correct_audio_url']);
            }
            $ordinary_audio = ll_tools_wordset_games_get_audio_details($word, 'isolation');
            $this->assertSame($recording, $ordinary_audio['audio_post_id']);
            $this->assertSame(ll_tools_resolve_audio_file_url($ordinary_path), $ordinary_audio['url']);
            $this->assertSame('gʷeʃ', $ordinary_audio['recording_ipa']);
            $this->assertSame('Gwêş', get_the_title($word));

            $draft_parent = self::factory()->post->create(['post_status' => 'draft']);
            wp_update_post(['ID' => $attachment, 'post_parent' => $draft_parent]);
            $this->assertSame([], ll_tools_zipa_build_cards($wordset, $settings, 'speaking-stack'));
        } finally {
            if ($attachment > 0) {
                wp_delete_attachment($attachment, true);
            }
            remove_filter('upload_dir', $test_upload_urls);
            remove_filter('home_url', $test_origin);
        }
    }

    public function test_access_is_scoped_to_the_configured_wordset_and_hosted_requires_a_manager(): void
    {
        $wordset = self::factory()->term->create(['taxonomy' => 'wordset']);
        $other = self::factory()->term->create(['taxonomy' => 'wordset']);
        $this->assertTrue(ll_tools_zipa_save_settings($wordset, [
            'enabled' => true, 'hostedEnabled' => true, 'audience' => 'everyone',
        ]));

        $configured = ll_tools_zipa_get_settings($wordset);
        $service = static fn(array $config): array => array_replace($config, ['endpoint' => 'https://example.org/stt']);
        add_filter('ll_tools_zipa_hosted_service', $service);
        try {
            wp_set_current_user(0);
            $this->assertTrue(ll_tools_zipa_can_play($wordset, $configured));
            $this->assertFalse(ll_tools_zipa_can_play($other, ll_tools_zipa_get_settings($other)));
            $this->assertFalse(ll_tools_zipa_can_use_hosted($wordset, $configured));

            wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
            $this->assertTrue(ll_tools_zipa_can_play($wordset, $configured));
            $this->assertFalse(ll_tools_zipa_can_use_hosted($wordset, $configured));

            wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
            $this->assertTrue(ll_tools_zipa_can_use_hosted($wordset, $configured));

            wp_set_current_user(0);
            update_term_meta($wordset, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
            $this->assertFalse(ll_tools_zipa_can_play($wordset, $configured));
        } finally {
            remove_filter('ll_tools_zipa_hosted_service', $service);
            wp_set_current_user(0);
        }
    }

    private function card(int $id, string $title, string $ipa): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'recording_ipa' => $ipa,
            'ipaVariants' => [],
            'speaking_target_text' => $ipa,
            'speaking_display_texts' => ['title' => $title],
        ];
    }
}
