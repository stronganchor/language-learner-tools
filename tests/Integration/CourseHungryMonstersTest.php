<?php
declare(strict_types=1);

final class CourseHungryMonstersTest extends LL_Tools_TestCase
{
    private function course(): array
    {
        ll_tools_install_user_progress_schema();
        wp_set_current_user(0);
        $ws = self::factory()->term->create(['taxonomy' => 'wordset']);
        $lesson = self::factory()->term->create(['taxonomy' => 'word-category']);
        ll_tools_set_category_wordset_owner($lesson, $ws);
        update_term_meta($ws, 'll_tools_picture_games_starter_category_id', $lesson);
        update_term_meta($ws, 'll_wordset_has_gender', 1);
        update_term_meta($ws, 'll_wordset_gender_options', ['Dişil', 'Eril']);
        update_term_meta($lesson, 'll_quiz_prompt_type', 'audio');
        update_term_meta($lesson, 'll_quiz_option_type', 'image');
        update_term_meta($lesson, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, ['bubble-pop']);
        return [get_term($ws, 'wordset'), $lesson];
    }

    private function word(WP_Term $course, int $lesson, string $gender, string $variant = ''): int
    {
        $name = 'test-' . wp_generate_password(8, false);
        $id = self::factory()->post->create([
            'post_type' => 'words', 'post_status' => 'publish', 'post_title' => $name,
        ]);
        wp_set_post_terms($id, [$lesson], 'word-category');
        wp_set_post_terms($id, [$course->term_id], 'wordset');
        update_post_meta($id, 'word_translation', $name);
        update_post_meta($id, 'll_grammatical_gender', $gender);
        if ($variant === 'plural') {
            update_post_meta($id, 'll_grammatical_plurality', 'plural');
        }
        $image = self::factory()->post->create([
            'post_type' => 'attachment', 'post_mime_type' => 'image/jpeg',
            'post_status' => 'inherit', 'post_title' => $name . '.jpg',
        ]);
        update_post_meta($image, '_wp_attached_file', '2026/03/' . $name . '.jpg');
        set_post_thumbnail($id, $image);
        foreach (['isolation', 'introduction', 'question'] as $type) {
            if (!get_term_by('slug', $type, 'recording_type')) {
                wp_insert_term(ucfirst($type), 'recording_type', ['slug' => $type]);
            }
            $intro = $type === 'introduction';
            $audio = self::factory()->post->create([
                'post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $id,
                'post_password' => $intro && $variant === 'private' ? 'protected' : '',
            ]);
            update_post_meta($audio, 'speaker_user_id', $intro && $variant === 'split' ? 42 : 41);
            update_post_meta($audio, 'audio_file_path', '/wp-content/uploads/' . $name . '-' . $type . '.mp3');
            update_post_meta($audio, 'recording_text', $type === 'question' ? $name . ' ho?' : 'unverified');
            if ($type !== 'question') {
                update_post_meta($audio, 'll_auto_transcription_review_fields', ['recording_text' => true]);
            }
            wp_set_post_terms($audio, [$type], 'recording_type');
        }
        return $id;
    }

    public function test_course_uses_its_own_public_audio_and_gender_labels_without_bingol_hints(): void
    {
        [$course, $lesson] = $this->course();
        $f = $this->word($course, $lesson, 'Dişil');
        $m = $this->word($course, $lesson, 'Eril');
        $this->word($course, $lesson, 'Eril', 'plural');
        $this->word($course, $lesson, 'Eril', 'split');
        $this->word($course, $lesson, 'Dişil', 'private');
        $this->word($course, $lesson, '');
        $this->completeLlToolsSimulatedRequest();
        $this->assertTrue(ll_tools_hungry_monsters_can_start($course));
        $this->assertTrue(ll_tools_wordset_games_guest_can_play('hungry-monsters', $course->term_id));
        $this->assertFalse(ll_tools_game_demos_allowed($course));
        $slugs = ['hungry-monsters', 'dragon-hatchery'];
        $counts = ll_tools_bingol_picture_game_decks($course, 0, $slugs, false);
        $this->assertSame(['hungry-monsters'], array_keys($counts));
        $this->assertEqualsCanonicalizing([$m, $f], $counts['hungry-monsters']);
        $launch = ll_tools_wordset_games_build_launch_entry('hungry-monsters', $course->term_id);
        $this->assertTrue($launch['launchable']);
        $deck = $launch['words'];
        $this->assertSame($counts['hungry-monsters'], array_column($deck, 'id'));
        $cards = array_column($deck, null, 'id');
        $this->assertSame('masculine', $cards[$m]['gender']);
        $this->assertSame('feminine', $cards[$f]['gender']);
        foreach ($deck as $card) {
            $this->assertSame('', $card['question']);
            $this->assertSame($card['title'], $card['label']);
            $this->assertStringEndsWith('-introduction.mp3', $card['intro']);
            $this->assertStringEndsWith('-isolation.mp3', $card['audio']);
            $this->assertArrayNotHasKey('recording_text', $card['audio_files'][0]);
        }

        update_term_meta($lesson, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, []);
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse(ll_tools_hungry_monsters_can_start($course));
    }

    public function test_child_visibility_and_course_access_are_checked_before_launch(): void
    {
        [$course, $lesson] = $this->course();
        $f = $this->word($course, $lesson, 'Dişil');
        foreach (range(1, 4) as $unused) {
            $this->word($course, $lesson, 'Eril');
        }
        $child = self::factory()->user->create(['role' => 'subscriber']);
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $this->assertTrue(ll_tools_family_link_child($parent, $child));
        $this->assertIsArray(ll_tools_family_set_child_age_range($parent, $child, '0-4'));
        wp_set_current_user($child);
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse(ll_tools_hungry_monsters_can_start($course));
        $this->assertIsArray(ll_tools_family_set_child_birth_year($parent, $child, ll_tools_family_current_year() - 4));
        $this->completeLlToolsSimulatedRequest();
        $this->assertTrue(ll_tools_hungry_monsters_can_start($course));
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['words' => [$f]]);
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse(ll_tools_hungry_monsters_can_start($course));
        $this->assertSame([], ll_tools_bingol_picture_game_decks($course, $parent, ['hungry-monsters'], true));

        wp_set_current_user(0);
        update_term_meta($course->term_id, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse(ll_tools_wordset_games_guest_can_play('hungry-monsters', $course->term_id));
        $this->assertNull(ll_tools_wordset_games_build_launch_entry('hungry-monsters', $course->term_id));
    }

    public function test_legacy_course_can_use_unconfigured_lessons_but_never_explicit_exclusions(): void
    {
        [$course, $lesson] = $this->course();
        delete_term_meta((int) $course->term_id, LL_TOOLS_AUTOMATIC_PICTURE_GAMES_META_KEY);
        delete_term_meta($lesson, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY);
        $this->word($course, $lesson, 'Dişil');
        $this->word($course, $lesson, 'Eril');
        $this->completeLlToolsSimulatedRequest();
        $this->assertTrue(ll_tools_hungry_monsters_can_start($course));
        update_term_meta($lesson, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, []);
        $this->completeLlToolsSimulatedRequest();
        $this->assertFalse(ll_tools_hungry_monsters_can_start($course));
    }

    public function test_two_roles_and_two_distinct_playable_pictures_are_required(): void
    {
        [$course, $lesson] = $this->course();
        foreach (range(1, 5) as $unused) {
            $this->word($course, $lesson, 'Eril');
        }
        $this->completeLlToolsSimulatedRequest();
        $this->assertTrue(ll_tools_bingol_monsters_available($course));
        $this->assertFalse(ll_tools_hungry_monsters_can_start($course));
        update_term_meta($course->term_id, 'll_wordset_gender_options', ['animate', 'inanimate']);
        $this->assertFalse(ll_tools_bingol_monsters_available($course));

        $this->assertSame([], ll_tools_bingol_monster_pool([
            ['gender' => 'masculine', 'image_attachment_id' => 1, 'option_image_keys' => ['sha256:shared']],
            ['gender' => 'feminine', 'image_attachment_id' => 2, 'option_image_keys' => ['sha256:shared']],
        ]));
    }
}
