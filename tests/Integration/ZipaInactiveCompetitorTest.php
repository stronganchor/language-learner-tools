<?php
declare(strict_types=1);

final class ZipaInactiveCompetitorTest extends LL_Tools_TestCase
{
    private const PROFILE = [
        'closeForms' => [
            21 => ['target' => 'tola', 'heard' => ['dola'], 'inactiveCompetitorWordId' => 22],
        ],
    ];

    public function test_both_games_credit_the_configured_close_form_when_its_competitor_is_inactive(): void
    {
        $cards = $this->cards();
        foreach ([0, 21] as $asked_id) {
            $result = ll_tools_zipa_score(10, 'dola', $cards, [21], $asked_id, self::PROFILE);
            $this->assertTrue($result['matched']);
            $this->assertSame(21, $result['word_id']);
            $this->assertSame('close', $result['bucket']);
            $this->assertSame(85, $result['score']);
            $this->assertSame('close_match', $result['reason']);
            $this->assertSame('Dola', $result['display_transcript_text']);
            $this->assertSame('Tola', $result['display_target_text']);
        }

        $result = ll_tools_zipa_score(10, 'dola', $cards, [21, 22], 0, self::PROFILE);
        $this->assertSame(22, $result['word_id']);
        $this->assertSame('right', $result['bucket']);
    }

    public function test_joined_forms_use_compact_pronunciations_and_keep_the_heard_spelling(): void
    {
        $profile = self::PROFILE;
        $profile['closeForms'][21]['heard'] = ['do la'];
        $cards = $this->cards();

        $result = ll_tools_zipa_score(10, 'dolasina', $cards, [21, 23], 0, $profile);
        $this->assertSame([21, 23], array_column($result['matches'], 'word_id'));
        $this->assertSame(['close', 'right'], array_column($result['matches'], 'bucket'));
        $this->assertSame(['Dola', 'Sina'], array_column($result['matches'], 'display_transcript_text'));
        $this->assertSame(['Tola', 'Sina'], array_column($result['matches'], 'display_target_text'));
        $this->assertSame('Dola Sina', $result['display_transcript_text']);

        $result = ll_tools_zipa_score(10, 'dolasina', $cards, [21], 21, $profile);
        $this->assertSame('close', $result['bucket']);
        $this->assertSame('Dola Sina', $result['display_transcript_text']);
        $this->assertSame('Tola', $result['display_target_text']);
    }

    public function test_fallback_does_not_choose_between_multiple_owners_or_multiple_active_rules(): void
    {
        $cards = $this->cards();
        $active = [21, 24];
        $profile = self::PROFILE;
        $profile['closeForms'][24] = ['target' => 'rola', 'heard' => ['dola'], 'inactiveCompetitorWordId' => 22];

        $result = ll_tools_zipa_score(10, 'dola', $cards, $active, 0, $profile);
        $this->assertFalse($result['matched']);
        $this->assertSame('inactive_card', $result['reason']);

        $cards[24]['ipaVariants'][] = 'dola';
        $result = ll_tools_zipa_score(10, 'dola', $cards, [21], 0, self::PROFILE);
        $this->assertFalse($result['matched']);
        $this->assertSame('ambiguous', $result['reason']);
    }

    public function test_fallback_requires_the_named_competitor_explicit_form_and_valid_reference(): void
    {
        foreach (['inactiveCompetitorWordId' => 23, 'heard' => ['dalo'], 'target' => 'talo'] as $key => $value) {
            $profile = self::PROFILE;
            $profile['closeForms'][21][$key] = $value;
            $result = ll_tools_zipa_score(10, 'dola', $this->cards(), [21], 0, $profile);
            $this->assertFalse($result['matched']);
            $this->assertSame('inactive_card', $result['reason']);
        }
    }

    private function cards(): array
    {
        $cards = [];
        foreach ([21 => 'Tola', 22 => 'Dola', 23 => 'Sina', 24 => 'Rola'] as $id => $title) {
            $ipa = strtolower($title);
            $cards[$id] = [
                'id' => $id,
                'title' => $title,
                'recording_ipa' => $ipa,
                'ipaVariants' => [],
                'speaking_target_text' => $ipa,
                'speaking_display_texts' => ['title' => $title],
            ];
        }
        return $cards;
    }
}
