<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

final class WordGridIpaLanguageCasingTest extends LL_Tools_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (function_exists('ll_tools_register_words_post_type')) {
            ll_tools_register_words_post_type();
        }
        if (function_exists('ll_tools_register_word_audio_post_type')) {
            ll_tools_register_word_audio_post_type();
        }
        if (function_exists('ll_tools_register_wordset_taxonomy')) {
            ll_tools_register_wordset_taxonomy();
        }

        register_taxonomy_for_object_type('wordset', 'words');
    }

    #[DataProvider('turkishStyleLanguageProvider')]
    public function test_wordset_ipa_letter_map_rebuild_uses_dotless_i_for_turkish_style_languages(
        string $language_code,
        string $recording_text,
        string $recording_ipa
    ): void {
        $wordset_id = $this->createWordset($language_code);
        $word_id = $this->createWord($wordset_id, 'IPA Case Word ' . wp_generate_password(6, false, false));
        $this->createRecording($word_id, $recording_text, $recording_ipa);

        update_term_meta($wordset_id, 'll_wordset_ipa_letter_map', [
            'i' => [
                'ɨ' => 99,
            ],
        ]);
        update_term_meta($wordset_id, 'll_wordset_ipa_letter_map_case_version', 1);

        $this->assertNotWPError(ll_tools_ipa_inventory_step($wordset_id));
        $map = ll_tools_word_grid_get_wordset_ipa_letter_map($wordset_id);

        $this->assertSame(1, (int) ($map['ı']['ɨ'] ?? 0));
        $this->assertFalse(isset($map['i']['ɨ']));
        $this->assertSame(
            LL_TOOLS_WORD_GRID_IPA_LETTER_MAP_CASE_VERSION,
            (int) ll_tools_ipa_inventory_get($wordset_id)['settings']['case_version']
        );
    }

    public function test_ipa_keyboard_letter_normalizer_uses_dotless_i_for_zazaki(): void
    {
        $this->assertSame('ı', ll_tools_ipa_keyboard_normalize_letter_key('I', 'zza'));
        $this->assertSame('i', ll_tools_ipa_keyboard_normalize_letter_key('İ', 'zza'));
    }

    public function test_transcript_case_normalizer_preserves_dotless_i_for_zazaki_wordsets(): void
    {
        $wordset_id = $this->createWordset('zza');

        $this->assertSame('Incı', ll_tools_normalize_transcript_case('INCI', [$wordset_id]));
    }

    public function test_dotless_i_is_normalized_to_near_close_front_vowel_in_ipa_fields(): void
    {
        $this->assertSame('bɪr qɪ', ll_tools_word_grid_normalize_ipa_input('bır qı'));
        $this->assertSame('bɪr qɪ', ll_tools_word_grid_sanitize_ipa('bır qı'));
        $this->assertSame('bɪr qɪ', ll_tools_word_grid_normalize_ipa_output('bır qı'));
    }

    public function test_dotless_i_recording_ipa_migration_updates_stored_transcriptions_and_caches(): void
    {
        delete_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_OPTION);
        delete_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_STATE_OPTION);
        delete_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_LOCK_OPTION);

        $wordset_id = $this->createWordset('zza');
        $word_id = $this->createWord($wordset_id, 'IPA Dotless Migration Word');
        $recording_id = $this->createRecording($word_id, 'Bır qı', 'bır qı');
        update_term_meta($wordset_id, 'll_wordset_ipa_special_chars', ['ı']);
        update_term_meta($wordset_id, 'll_wordset_ipa_letter_map', [
            'ı' => [
                'ı' => 2,
            ],
        ]);

        $batch_size_filter = static function (): int {
            return 1;
        };
        add_filter('ll_tools_dotless_i_ipa_migration_batch_size', $batch_size_filter);
        try {
            ll_tools_run_dotless_i_recording_ipa_migration_batch();
        } finally {
            remove_filter('ll_tools_dotless_i_ipa_migration_batch_size', $batch_size_filter);
        }

        $this->assertSame('bɪr qɪ', (string) get_post_meta($recording_id, 'recording_ipa', true));
        $this->assertSame(1, (int) get_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_OPTION, 0));
        $this->assertSame('complete', (string) (ll_tools_dotless_i_recording_ipa_migration_state()['status'] ?? ''));
        $this->assertFalse(get_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_LOCK_OPTION, false));

        ll_tools_word_grid_run_wordset_ipa_rebuild($wordset_id);
        $symbols = ll_tools_word_grid_get_wordset_ipa_auto_symbols($wordset_id);
        $this->assertContains('ɪ', $symbols);
        $this->assertNotContains('ı', $symbols);

        $this->assertNotWPError(ll_tools_ipa_inventory_step($wordset_id));
        $map = ll_tools_word_grid_get_wordset_ipa_letter_map($wordset_id);
        $this->assertSame(2, (int) ($map['ı']['ɪ'] ?? 0));
        $this->assertFalse(isset($map['ı']['ı']));
    }

    public function test_dotless_i_migration_init_only_schedules_bounded_cron_work(): void
    {
        delete_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_OPTION);
        delete_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_STATE_OPTION);
        wp_clear_scheduled_hook(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_HOOK);

        $wordset_id = $this->createWordset('zza');
        $word_id = $this->createWord($wordset_id, 'IPA Scheduled Migration Word');
        $recording_id = $this->createRecording($word_id, 'Bır', 'bır');

        ll_tools_maybe_normalize_dotless_i_recording_ipa_meta();

        $this->assertNotFalse(wp_next_scheduled(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_HOOK));
        $this->assertSame('bır', (string) get_post_meta($recording_id, 'recording_ipa', true));
        $this->assertSame(0, (int) get_option(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_OPTION, 0));

        wp_clear_scheduled_hook(LL_TOOLS_DOTLESS_I_IPA_MIGRATION_HOOK);
    }

    public static function turkishStyleLanguageProvider(): array
    {
        return [
            'turkish' => ['tr', 'Irmak', 'ɨɾmak'],
            'zazaki' => ['zza', 'Ina', 'ɨna'],
        ];
    }

    private function createWordset(string $language_code): int
    {
        $term = wp_insert_term('IPA Case Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertIsArray($term);
        $this->assertFalse(is_wp_error($term));

        $wordset_id = (int) ($term['term_id'] ?? 0);
        $this->assertGreaterThan(0, $wordset_id);
        update_term_meta($wordset_id, 'll_language', $language_code);
        update_term_meta($wordset_id, LL_TOOLS_WORDSET_RECORDING_TRANSCRIPTION_MODE_META_KEY, 'ipa');

        return $wordset_id;
    }

    private function createWord(int $wordset_id, string $title): int
    {
        $word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title,
        ]);

        wp_set_object_terms($word_id, [$wordset_id], 'wordset', false);

        return $word_id;
    }

    private function createRecording(int $word_id, string $recording_text, string $recording_ipa): int
    {
        $recording_id = self::factory()->post->create([
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word_id,
            'post_title' => 'IPA Case Recording ' . wp_generate_password(6, false, false),
        ]);

        update_post_meta($recording_id, 'recording_text', $recording_text);
        update_post_meta($recording_id, 'recording_ipa', $recording_ipa);

        return $recording_id;
    }
}
