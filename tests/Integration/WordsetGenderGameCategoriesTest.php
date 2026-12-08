<?php
declare(strict_types=1);

final class WordsetGenderGameCategoriesTest extends LL_Tools_TestCase
{
    public function test_category_game_only_uses_current_wordset_public_marked_words_and_exact_selection(): void
    {
        wp_set_current_user(0);
        $course = $this->wordset();
        $other = $this->wordset();
        $animals = $this->category($course, 'Animals');
        $tools = $this->category($course, 'Tools');
        $private = $this->category($course, 'Private words');
        $foreign = $this->category($other, 'Other course');
        $blank = $this->category($course, 'No marked words');
        update_term_meta($private, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');

        $dog = $this->word($course, $animals, 'Dog', 'm');
        $hen = $this->word($course, $animals, 'Hen', 'Dişil');
        $shears = $this->word($course, $tools, 'Shears', 'Örnek');
        $secret = $this->word($course, $private, 'Secret', 'Eril');
        $foreign_word = $this->word($other, $foreign, 'Giraffe', 'Eril');
        $wrong_wordset = $this->word($other, $animals, 'Tiger', 'Eril');
        $password = $this->word($course, $animals, 'Unshared', 'Dişil', ['post_password' => 'secret']);
        $draft = $this->word($course, $animals, 'Draft', 'Dişil', ['post_status' => 'draft']);
        $unmarked = $this->word($course, $blank, 'Unknown', '');
        $this->word($course, $blank, 'Misconfigured', 'UNKNOWN');

        $this->assertSame([$animals, $tools], array_column(ll_tools_gender_game_category_choices($course), 'id'));
        $payload = ll_tools_gender_game_category_payload(
            $course,
            $animals,
            [$hen, $secret, $dog, $hen, $password, $draft, $unmarked, $wrong_wordset, $foreign_word, $shears]
        );
        $this->assertSame($animals, $payload['categoryId']);
        $this->assertSame([$hen, $dog], array_column($payload['items'], 'wordId'));
        $this->assertSame(['feminine', 'masculine'], array_column($payload['items'], 'gender'));
        $this->assertSame(['Hen', 'Dog'], array_column($payload['items'], 'wordText'));
        $this->assertSame(['Eril', 'Dişil', 'Örnek'], array_column($payload['genderOptions'], 'label'));
        $this->assertSame('', $payload['items'][0]['isolation']);
        $this->assertSame([], $payload['agreementSamples']);
        $generic = ll_tools_gender_game_category_payload($course, $tools);
        $this->assertSame($shears, $generic['items'][0]['wordId']);
        $this->assertSame($generic['genderOptions'][2]['key'], $generic['items'][0]['gender']);
        $this->assertSame([], ll_tools_gender_game_category_payload($course, $private, [$secret]));
        $this->assertSame([], ll_tools_gender_game_category_payload($course, $foreign, [$foreign_word]));
        $this->assertSame([], ll_tools_gender_game_category_payload($course, $animals, []));
    }

    public function test_activity_keeps_published_reviewed_audio_and_hides_pending_or_password_protected_material(): void
    {
        wp_set_current_user(0);
        $course = $this->wordset();
        $category = $this->category($course, 'Kitchen');
        $word = $this->word($course, $category, 'Kettle', 'Eril');
        $isolation = $this->audio($word, 'isolation', 'Kettle');
        $this->audio($word, 'question', 'Where is the kettle?');
        $pending = $this->audio($word, 'introduction', 'Draft phrase.');
        update_post_meta($pending, 'll_auto_transcription_review_fields', ['recording_text' => true]);
        $private = $this->audio($word, 'introduction', 'Private phrase.', ['post_password' => 'secret']);

        $round = ll_tools_gender_game_category_payload($course, $category)['items'][0];
        $this->assertSame('Kettle', $round['wordText']);
        $this->assertStringContainsString('isolation.mp3', $round['isolation']);
        $this->assertStringContainsString('question.mp3', $round['sentence']);
        $this->assertSame('Where is the kettle?', $round['sentenceText']);

        update_post_meta($isolation, 'll_auto_transcription_review_fields', ['recording_text' => true]);
        $this->assertSame('', ll_tools_gender_game_category_payload($course, $category)['items'][0]['isolation']);
        $this->assertSame('secret', get_post($private)->post_password);
    }

    public function test_gender_markings_survive_legacy_latin1_storage_and_connection(): void
    {
        global $wpdb;
        wp_set_current_user(0);
        $course = $this->wordset();
        $safe_category = $this->category($course, 'Standard encoding');
        $legacy_category = $this->category($course, 'Legacy encoding');
        $safe = $this->word($course, $safe_category, 'Hen', 'Dişil');
        $legacy = $this->word($course, $legacy_category, 'Duck', '');
        $this->assertSame(['Eril', 'Dişil', 'Örnek'], ll_tools_wordset_get_gender_options((int) $course->term_id));
        $previous = $wpdb->get_row('SELECT @@character_set_client AS client_charset, @@character_set_connection AS connection_charset, @@character_set_results AS results_charset, @@collation_connection AS connection_collation', ARRAY_A);

        $wpdb->set_charset($wpdb->dbh, 'latin1', 'latin1_swedish_ci');
        try {
            update_post_meta($legacy, 'll_grammatical_gender', 'Dişil');
            $stored = $wpdb->get_var($wpdb->prepare(
                "SELECT HEX(meta_value) FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='ll_grammatical_gender'",
                $legacy
            ));
            $this->assertNotSame(strtoupper(bin2hex('Dişil')), $stored);
            $this->assertContains($legacy_category, array_column(ll_tools_gender_game_category_choices($course), 'id'));
            $this->assertSame([$legacy => 'feminine'], ll_tools_gender_game_word_candidates($course, $legacy_category, [$legacy]));
            $this->assertSame([$safe => 'feminine'], ll_tools_gender_game_word_candidates($course, $safe_category, [$safe]));
        } finally {
            $wpdb->set_charset($wpdb->dbh, $previous['client_charset']);
            $wpdb->query($wpdb->prepare(
                'SET character_set_connection = %s, character_set_results = %s, collation_connection = %s',
                $previous['connection_charset'], $previous['results_charset'], $previous['connection_collation']
            ));
        }
        $this->assertSame([$legacy => 'feminine'], ll_tools_gender_game_word_candidates($course, $legacy_category, [$legacy]));
    }

    public function test_shared_question_frame_keeps_the_targets_full_question_recording(): void
    {
        $item = ['gender' => 'feminine', 'agreementSampleEligible' => true];
        $isolation = ['text' => 'Mışmış'];
        $question = ['text' => 'Mışmış ha ça da?', 'url' => '/target-question.mp3', 'preferred' => true];
        $agreement = [
            'samples' => [
                'feminine' => ['text' => 'ha', 'url' => '/ha.mp3'],
                'masculine' => ['text' => 'ho', 'url' => '/ho.mp3'],
            ],
            'noun_clips' => ['feminine' => '/masked-noun-ha.mp3', 'masculine' => '/masked-noun-ho.mp3'],
            'cloze_tail' => '/masked-agreement-tail.mp3',
        ];

        $frame = ll_tools_gender_game_shared_question($item, $isolation, $question, $agreement);
        $this->assertSame('question', $frame['frame']);
        $this->assertSame('/target-question.mp3', $frame['sentence']);
        $this->assertSame('Mışmış ha ça da?', $frame['sentenceText']);
        $this->assertSame('/masked-noun-ha.mp3', $frame['nounClip']);
        $this->assertSame('{blank} ha ça da', $frame['nounMaskedText']);
        $this->assertSame('/masked-agreement-tail.mp3', $frame['agreementClip']);
        $this->assertTrue($frame['agreementPromptIsolation']);
        $this->assertSame('Mışmış ho ça da', $frame['alternateText']);
        $this->assertSame('/ha.mp3', $frame['agreementChoice']);
        $this->assertSame('/ho.mp3', $frame['alternateAgreementChoice']);

        $this->assertSame([], ll_tools_gender_game_shared_question($item, ['text' => 'A different noun'], $question, $agreement));
        $this->assertSame([], ll_tools_gender_game_shared_question($item, $isolation, ['preferred' => false] + $question, $agreement));
        $this->assertSame([], ll_tools_gender_game_shared_question($item, $isolation, ['text' => 'Mışmış ho ça da'] + $question, $agreement));
        $this->assertSame([], ll_tools_gender_game_shared_question($item, $isolation, ['text' => 'Êya yo mışmışa'] + $question, $agreement));
    }

    public function test_curated_agreement_requires_unchanged_questions_from_the_same_speaker(): void
    {
        wp_set_current_user(0);
        $course = $this->wordset();
        $category = $this->category($course, 'Household');
        $speaker = self::factory()->user->create();
        $other = self::factory()->user->create();
        $pilot = ['category_id' => $category, 'items' => [], 'agreement_choices' => ['question' => []]];
        foreach (['masculine' => 'ho', 'feminine' => 'ha'] as $role => $text) {
            $word = $this->word($course, $category, $role, $role);
            $sentence = "$role $text";
            $audio = $this->audio($word, 'question', $sentence);
            update_post_meta($audio, 'speaker_user_id', $speaker);
            $pilot['items'][] = [
                'word_id' => $word, 'sentence_audio_id' => $audio, 'sentence_text' => $sentence,
                'source_audio_path' => get_post_meta($audio, 'audio_file_path', true),
            ];
            $pilot['agreement_choices']['question'][$role] = [
                'word_id' => $word, 'text' => $text, 'clip' => "media/game-gender/agreement-$text.mp3",
            ];
        }

        $agreement = ll_tools_gender_game_verify_agreement_samples($course, $pilot);
        $this->assertSame($speaker, $agreement['speaker']);
        $this->assertSame(['ho', 'ha'], array_column($agreement['samples'], 'text'));
        update_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        $this->assertSame([], ll_tools_gender_game_verify_agreement_samples($course, $pilot));
        update_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'public');
        update_post_meta($audio, 'speaker_user_id', $other);
        $this->assertSame([], ll_tools_gender_game_verify_agreement_samples($course, $pilot));
        update_post_meta($audio, 'speaker_user_id', $speaker);
        update_post_meta($audio, 'recording_text', 'Changed transcript.');
        $this->assertSame([], ll_tools_gender_game_verify_agreement_samples($course, $pilot));
        $this->assertSame([], ll_tools_gender_game_agreement_samples($course));
    }

    public function test_child_account_access_applies_before_category_discovery_and_play(): void
    {
        $course = $this->wordset();
        $category = $this->category($course, 'Hidden animals');
        $animal = $this->word($course, $category, 'Hidden animal', 'Eril');
        $parent = self::factory()->user->create(['role' => 'subscriber']);
        $child = self::factory()->user->create(['role' => 'subscriber']);
        add_user_meta($child, ll_tools_family_parent_meta_key(), $parent);
        update_user_meta($child, ll_tools_family_age_range_meta_key(), '5-9');
        wp_set_current_user($child);
        $this->assertSame([], ll_tools_gender_game_category_choices($course));
        $this->assertSame([], ll_tools_gender_game_category_payload($course, $category));

        update_user_meta($child, ll_tools_family_age_range_meta_key(), '10+');
        update_option(LL_TOOLS_CHILD_PROFILE_HIDDEN_CONTENT_OPTION, ['words' => [$animal]]);
        $this->assertSame([], ll_tools_gender_game_category_choices($course));
        $this->assertSame([], ll_tools_gender_game_category_payload($course, $category, [$animal]));

        wp_set_current_user($parent);
        $this->assertSame([$category], array_column(ll_tools_gender_game_category_choices($course), 'id'));
        $this->assertSame([$animal], array_column(ll_tools_gender_game_category_payload($course, $category)['items'], 'wordId'));
    }

    private function wordset(): WP_Term
    {
        $id = self::factory()->term->create(['taxonomy' => 'wordset']);
        update_term_meta($id, 'll_wordset_has_gender', 1);
        update_term_meta($id, 'll_wordset_gender_options', ['Eril', 'Dişil', 'Örnek']);
        return get_term($id, 'wordset');
    }

    private function category(WP_Term $course, string $name): int
    {
        $id = self::factory()->term->create(['taxonomy' => 'word-category', 'name' => $name]);
        ll_tools_set_category_wordset_owner($id, (int) $course->term_id);
        return $id;
    }

    private function word(WP_Term $course, int $category, string $title, string $gender, array $fields = []): int
    {
        $id = self::factory()->post->create($fields + [
            'post_type' => 'words', 'post_status' => 'publish', 'post_title' => $title,
        ]);
        wp_set_object_terms($id, [(int) $course->term_id], 'wordset');
        wp_set_object_terms($id, [$category], 'word-category');
        update_post_meta($id, LL_TOOLS_WORD_TARGET_TEXT_META_KEY, $title);
        if ($gender !== '') {
            update_post_meta($id, 'll_grammatical_gender', $gender);
        }
        return $id;
    }

    private function audio(int $word, string $type, string $text, array $fields = []): int
    {
        $id = self::factory()->post->create($fields + [
            'post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word,
        ]);
        update_post_meta($id, 'audio_file_path', "/wp-content/uploads/$id-$type.mp3");
        update_post_meta($id, 'recording_type', $type);
        update_post_meta($id, 'recording_text', $text);
        return $id;
    }
}
