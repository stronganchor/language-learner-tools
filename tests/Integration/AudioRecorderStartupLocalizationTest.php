<?php
declare(strict_types=1);

final class AudioRecorderStartupLocalizationTest extends LL_Tools_TestCase
{
    public function test_audio_recording_shortcode_localizes_startup_strings_for_new_word_recorder(): void
    {
        ll_tools_register_or_refresh_audio_recorder_role();

        $admin_id = self::factory()->user->create([
            'role' => 'administrator',
        ]);
        $admin = get_user_by('id', $admin_id);
        $this->assertInstanceOf(WP_User::class, $admin);
        $admin->add_cap('view_ll_tools');
        clean_user_cache($admin_id);
        wp_set_current_user($admin_id);

        $wordset_slug = 'recorder-startup-localization-wordset';
        $this->ensure_term('wordset', 'Recorder Startup Localization Wordset', $wordset_slug);

        $output = do_shortcode('[audio_recording_interface wordset="' . $wordset_slug . '" allow_new_words="1"]');

        $this->assertStringContainsString('id="ll-new-word-record-btn"', $output);
        $this->assertStringContainsString('id="ll-new-word-recording-indicator"', $output);
        $this->assertStringContainsString('id="ll-new-word-recording-meter"', $output);
        $this->assertStringContainsString('id="ll-new-word-status"', $output);
        $this->assert_mic_opt_ins($output, 1);

        $localized = wp_scripts()->get_data('ll-audio-recorder', 'data');
        $this->assertIsString($localized);
        $this->assertStringContainsString('recording_starting', $localized);
        $this->assertStringContainsString('new_word_label', $localized);
        $this->assertGreaterThan(0, preg_match_all('/^var ll_recorder_data = (.+);$/m', $localized, $matches));
        $strings = json_decode(end($matches[1]), true, 512, JSON_THROW_ON_ERROR)['i18n'];
        $this->assertSame(__('Keep mic on between takes', 'll-tools-text-domain'), $strings['keep_mic_on']);
        $this->assertSame(__('Mic on between takes', 'll-tools-text-domain'), $strings['mic_ready']);
        $this->assertSame(__('Microphone disconnected. Try recording again.', 'll-tools-text-domain'), $strings['mic_interrupted']);
    }

    public function test_mic_reuse_is_opt_in_in_category_and_processed_review_controls(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $wordset = $this->ensure_term('wordset', 'Mic Session', 'mic-session');
        $category = $this->ensure_term('word-category', 'Mic Prompts', 'mic-prompts');
        ll_tools_set_category_wordset_owner($category, $wordset, $category);
        $output = do_shortcode('[audio_recording_interface wordset="mic-session" category="mic-prompts" auto_process_recordings="1"]');

        $this->assertStringContainsString('id="ll-record-btn"', $output);
        $this->assertStringContainsString('id="ll-recording-review-overlay"', $output);
        $this->assert_mic_opt_ins($output, 2);
    }

    public function test_keep_mic_default_is_scoped_to_the_signed_in_account(): void
    {
        $recorder = self::factory()->user->create(['role' => 'administrator']);
        $other = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($recorder);
        $wordset = $this->ensure_term('wordset', 'Mic Account', 'mic-account');
        $category = $this->ensure_term('word-category', 'Mic Account Prompts', 'mic-account-prompts');
        ll_tools_set_category_wordset_owner($category, $wordset, $category);
        $shortcode = '[audio_recording_interface wordset="mic-account" category="mic-account-prompts" auto_process_recordings="1"]';

        update_user_option($recorder, 'll_tools_recorder_keep_mic_on', '1');
        $this->assert_mic_opt_ins(do_shortcode($shortcode), 2, true);
        $this->assert_mic_opt_ins(do_shortcode('[audio_recording_interface wordset="mic-account" allow_new_words="1"]'), 1, true);

        wp_set_current_user($other);
        $this->assert_mic_opt_ins(do_shortcode($shortcode), 2);
        wp_set_current_user($recorder);
        delete_user_option($recorder, 'll_tools_recorder_keep_mic_on');
        $this->assert_mic_opt_ins(do_shortcode($shortcode), 2);
    }

    private function assert_mic_opt_ins(string $html, int $expected, bool $checked = false): void
    {
        $tags = new WP_HTML_Tag_Processor($html);
        for ($i = 0; $i < $expected; ++$i) {
            $this->assertTrue($tags->next_tag(['tag_name' => 'LABEL', 'class_name' => 'll-keep-mic']));
            $this->assertTrue($tags->next_tag(['tag_name' => 'INPUT', 'class_name' => 'll-keep-mic-input']));
            $this->assertSame('checkbox', $tags->get_attribute('type'));
            $this->assertSame($checked, $tags->get_attribute('checked') !== null);
            $this->assertSame('off', $tags->get_attribute('autocomplete'));
            $this->assertTrue($tags->next_tag(['class_name' => 'll-keep-mic-label']));
            $this->assertSame('polite', $tags->get_attribute('aria-live'));
        }
        $this->assertFalse($tags->next_tag(['class_name' => 'll-keep-mic-input']));
    }

    private function ensure_term(string $taxonomy, string $name, string $slug): int
    {
        $existing = get_term_by('slug', $slug, $taxonomy);
        if ($existing instanceof WP_Term) {
            return (int) $existing->term_id;
        }

        $created = wp_insert_term($name, $taxonomy, ['slug' => $slug]);
        $this->assertFalse(is_wp_error($created));
        $this->assertIsArray($created);

        return (int) $created['term_id'];
    }
}
