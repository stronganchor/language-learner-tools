<?php
declare(strict_types=1);

final class AutomaticPictureGameDefaultsTest extends LL_Tools_TestCase
{
    private const DEFAULTS = ['space-shooter', 'bubble-pop'];

    private function createGameTerm(string $taxonomy): int
    {
        $result = wp_insert_term('Picture games ' . wp_generate_password(10, false), $taxonomy);
        $this->assertIsArray($result);
        return (int) $result['term_id'];
    }

    public function test_only_new_wordsets_supply_defaults_after_owner_assignment(): void
    {
        $wordset = $this->createGameTerm('wordset');
        $lesson = $this->createGameTerm('word-category');
        $this->assertTrue(ll_tools_wordset_auto_picture_games($wordset));
        $this->assertSame([], ll_tools_get_category_enabled_games($lesson));

        ll_tools_set_category_wordset_owner($lesson, $wordset);
        $this->assertSame(self::DEFAULTS, ll_tools_get_category_enabled_games($lesson));
        $this->assertFalse(metadata_exists('term', $lesson, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY));

        // Simulate a pre-existing course. Editing it must not reset the policy.
        delete_term_meta($wordset, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        wp_update_term($wordset, 'wordset', ['description' => 'Existing course']);
        $this->assertFalse(ll_tools_wordset_auto_picture_games($wordset));
        $this->assertSame([], ll_tools_get_category_enabled_games($lesson));
    }

    public function test_explicit_local_or_inherited_games_including_empty_override_defaults(): void
    {
        $wordset = $this->createGameTerm('wordset');
        $source = $this->createGameTerm('word-category');
        $lesson = $this->createGameTerm('word-category');
        ll_tools_set_category_wordset_owner($lesson, $wordset, $source);
        $this->assertSame(self::DEFAULTS, ll_tools_get_category_enabled_games($lesson));

        update_term_meta($source, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, []);
        $this->assertSame([], ll_tools_get_category_enabled_games($lesson));
        update_term_meta($source, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['line-up']);
        $this->assertSame(['line-up'], ll_tools_get_category_enabled_games($lesson));
        update_term_meta($lesson, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, []);
        $this->assertSame([], ll_tools_get_category_enabled_games($lesson));
        update_term_meta($lesson, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['bubble-pop']);
        $this->assertSame(['bubble-pop'], ll_tools_get_category_enabled_games($lesson));
    }

    public function test_wordset_form_opt_out_survives_creation_and_requires_a_nonce_to_change(): void
    {
        $admin = wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $admin->add_cap('edit_wordsets');
        $original = $_POST;
        try {
            $_POST = [
                'll_wordset_meta_nonce' => wp_create_nonce('ll_wordset_meta'),
                'll_tools_automatic_picture_games' => '0',
            ];
            $wordset = $this->createGameTerm('wordset');
            $lesson = $this->createGameTerm('word-category');
            ll_tools_set_category_wordset_owner($lesson, $wordset);
            $this->assertFalse(ll_tools_wordset_auto_picture_games($wordset));
            $this->assertTrue(ll_tools_category_has_wordset_game_policy($lesson));
            $this->assertSame([], ll_tools_get_category_enabled_games($lesson));

            $_POST = ['ll_tools_automatic_picture_games' => '1'];
            ll_save_wordset_language($wordset);
            $this->assertFalse(ll_tools_wordset_auto_picture_games($wordset));
            $_POST['ll_wordset_meta_nonce'] = wp_create_nonce('ll_wordset_meta');
            ll_save_wordset_language($wordset);
            $this->assertSame(self::DEFAULTS, ll_tools_get_category_enabled_games($lesson));
        } finally {
            $_POST = $original;
        }
    }

    public function test_blank_add_form_inherits_but_unchecking_all_on_edit_disables_games(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $wordset = $this->createGameTerm('wordset');
        $lesson = $this->createGameTerm('word-category');
        $fields = [
            '_ll_vocab_lesson_category_settings_render_complete' => '1',
            'll_category_enabled_games_submitted' => '1',
            'll_quiz_prompt_type' => 'audio',
            'll_quiz_option_type' => 'image',
        ];
        $created = ll_tools_save_word_category_shared_settings_request($lesson, $fields + [
            '_wpnonce_add-tag' => wp_create_nonce('add-tag'),
            'll_vocab_lesson_category_settings_revision' => '0',
            'll_category_default_games_if_empty' => '1',
        ], false);
        $this->assertIsArray($created);
        ll_tools_set_category_wordset_owner($lesson, $wordset);
        $this->assertSame(self::DEFAULTS, ll_tools_get_category_enabled_games($lesson));

        $state = ll_tools_read_vocab_lesson_category_settings_revision_state($lesson);
        $saved = ll_tools_save_word_category_shared_settings_request($lesson, $fields + [
            '_wpnonce' => wp_create_nonce('update-tag_' . $lesson),
            'll_vocab_lesson_category_settings_revision' => (string) $state['revision'],
        ], true);
        $this->assertIsArray($saved);
        $this->assertSame([], ll_tools_get_category_enabled_games($lesson));
    }

    public function test_incomplete_policy_read_is_retryable(): void
    {
        $wordset = $this->createGameTerm('wordset');
        $lesson = $this->createGameTerm('word-category');
        ll_tools_set_category_wordset_owner($lesson, $wordset);
        $fail = static function ($value, $id, $key) use ($wordset) {
            if ((int) $id === $wordset && $key === LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY) {
                $GLOBALS['wpdb']->last_error = 'Failed game policy read';
                return '';
            }
            return $value;
        };
        add_filter('get_term_metadata', $fail, 10, 3);
        try {
            $this->assertSame([], ll_tools_get_category_enabled_games($lesson, $complete));
            $this->assertFalse($complete);
        } finally {
            remove_filter('get_term_metadata', $fail, 10);
            $GLOBALS['wpdb']->last_error = '';
        }
        $this->assertSame(self::DEFAULTS, ll_tools_get_category_enabled_games($lesson, $complete));
        $this->assertTrue($complete);
    }
}
