<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

final class LmsAssignmentExperienceTest extends LL_Tools_TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(ll_tools_install_lms_assignment_schema());
        $this->assertTrue(ll_tools_install_grade_delivery_schema());
        $this->assertTrue(ll_tools_install_user_progress_schema());
        delete_option(LL_TOOLS_USER_PROGRESS_CORE_ENGINE_OPTION);
        $this->assertTrue((bool) ll_tools_user_progress_core_engine_status(true)['ready']);
        ll_tools_register_or_refresh_teacher_role();
        ll_tools_register_or_refresh_learner_role();
    }

    public function test_category_authoring_is_bounded_scoped_and_preserves_private_immutable_snapshot(): void
    {
        $fixture = $this->fixture();
        wp_set_current_user($fixture['teacher']);
        $assignment = ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category'], ['grade_policy' => 'best', 'attempt_limit' => 2]);
        $this->assertIsArray($assignment);
        $revision = ll_tools_lms_assignment_get_revision((int) $assignment['current_revision_id']);
        $this->assertSame(2, (int) $revision['manifest_schema']);
        $manifest = ll_tools_lms_assignment_revision_manifest($revision);
        $this->assertIsArray($manifest);
        $this->assertCount(5, $manifest['items']);
        $public = ll_tools_lms_assignment_public_manifest($manifest);
        $this->assertSame(2, $public['schema']);
        foreach ($public['items'] as $item) {
            $this->assertArrayNotHasKey('vocabulary', $item);
            foreach ($item['options'] as $option) { $this->assertArrayNotHasKey('correct', $option); }
        }
        $before = $revision['manifest_json'];
        wp_update_post(['ID' => $fixture['words'][0], 'post_title' => 'Changed later']);
        $this->assertSame($before, ll_tools_lms_assignment_get_revision((int) $revision['id'])['manifest_json']);
        $outsider = self::factory()->user->create(['role' => 'll_tools_teacher']);
        $this->assertWPError(ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category'], [], $outsider));
        $this->assertWPError(ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category'], ['word_ids' => array_slice($fixture['words'], 0, 4)]));
        $other = $this->fixture();
        wp_set_current_user($fixture['teacher']);
        $this->assertWPError(ll_tools_lms_assignment_create_from_category($fixture['class'], $other['category']));
        $bad_manifest = $manifest;
        $bad_manifest['items'][0]['vocabulary']['wordset_id'] = $other['wordset'];
        $this->assertWPError(ll_tools_lms_assignment_create($fixture['class'], ['title' => 'Foreign snapshot', 'manifest' => $bad_manifest], $fixture['teacher']));
        $bad_manifest = $manifest;
        $bad_manifest['items'][0]['prompt']['image'] = 'javascript:alert(1)';
        $this->assertWPError(ll_tools_lms_assignment_normalize_manifest($bad_manifest));
    }

    public function test_generic_category_authoring_still_requires_an_explicit_subset_for_large_categories(): void
    {
        $fixture = $this->fixture(16);
        wp_set_current_user($fixture['teacher']);
        $error = ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category']);
        $this->assertWPError($error);
        $this->assertSame('assignment_word_scope', $error->get_error_code());

        $selected = array_slice($fixture['words'], 1, 15);
        $assignment = ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category'], ['word_ids' => $selected]);
        $this->assertIsArray($assignment);
        $revision = ll_tools_lms_assignment_get_revision((int) $assignment['current_revision_id']);
        $manifest = ll_tools_lms_assignment_revision_manifest($revision);
        $this->assertEqualsCanonicalizing($selected, array_column(array_column($manifest['items'], 'vocabulary'), 'word_id'));
    }

    public function test_moodle_category_authoring_chooses_a_fixed_playable_subset(): void
    {
        $fixture = $this->fixture(16);
        update_term_meta($fixture['category'], 'll_quiz_prompt_type', 'audio');
        if (!term_exists('isolation', 'recording_type')) {
            $this->assertIsArray(wp_insert_term('Isolation', 'recording_type', ['slug' => 'isolation']));
        }
        $recordedWords = array_slice($fixture['words'], 1);
        foreach ($recordedWords as $wordId) {
            $audioId = self::factory()->post->create([
                'post_type' => 'word_audio', 'post_status' => 'publish',
                'post_parent' => $wordId, 'post_title' => 'Isolation recording',
            ]);
            update_post_meta($audioId, 'audio_file_path', '/wp-content/uploads/assignment-' . $audioId . '.mp3');
            wp_set_object_terms($audioId, ['isolation'], 'recording_type');
        }
        ll_tools_reset_word_practice_recording_types_request_cache();
        wp_set_current_user($fixture['teacher']);
        $assignment = ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category'], [], $fixture['teacher'], true);
        $this->assertIsArray($assignment);
        $this->assertTrue(ll_tools_lms_assignment_publish((int) $assignment['id'], $fixture['teacher']));
        $revision = ll_tools_lms_assignment_get_revision((int) $assignment['current_revision_id']);
        $manifest = ll_tools_lms_assignment_revision_manifest($revision);
        $this->assertCount(15, $manifest['items']);
        $wordIds = array_column(array_column($manifest['items'], 'vocabulary'), 'word_id');
        $this->assertCount(15, array_unique($wordIds));
        $this->assertEqualsCanonicalizing($recordedWords, $wordIds);
        foreach ($manifest['items'] as $item) {
            $this->assertNotSame('', $item['prompt']['audio']);
            $this->assertGreaterThanOrEqual(2, count($item['options']));
            $this->assertSame(1, count(array_filter($item['options'], static fn($option) => $option['correct'])));
        }
    }

    public function test_full_lesson_preserves_every_answer_across_resume_and_final_scoring(): void
    {
        $fixture = $this->fixture(18);
        wp_set_current_user($fixture['teacher']);
        $assignment = ll_tools_lms_assignment_create_from_category(
            $fixture['class'], $fixture['category'], ['points_maximum' => 100], $fixture['teacher'], false, true
        );
        $this->assertIsArray($assignment);
        $this->assertTrue(ll_tools_lms_assignment_publish((int) $assignment['id'], $fixture['teacher']));
        $revision = ll_tools_lms_assignment_get_revision((int) $assignment['current_revision_id']);
        $manifest = ll_tools_lms_assignment_revision_manifest($revision);
        $this->assertEqualsCanonicalizing($fixture['words'], array_column(array_column($manifest['items'], 'vocabulary'), 'word_id'));

        wp_set_current_user($fixture['learner']);
        $started = ll_tools_lms_assignment_start_attempt((int) $assignment['id'], $fixture['learner']);
        $this->assertIsArray($started);
        $attemptUuid = $started['attempt']['attempt_uuid'];
        $expectedAnswers = [];
        foreach ($manifest['items'] as $index => $item) {
            $option = $this->optionKey($item, $index < 16);
            $answer = ll_tools_lms_assignment_submit_answer(
                $attemptUuid, wp_generate_uuid4(), $item['key'], $option, $fixture['learner']
            );
            $this->assertIsArray($answer);
            $expectedAnswers[] = ['item_key' => $item['key'], 'option_key' => $option];
            if ($index === 15) {
                $resumed = ll_tools_lms_assignment_player_state($assignment['assignment_uuid'], $fixture['learner']);
                $this->assertSame($attemptUuid, $resumed['attempt']['attempt_uuid']);
                $this->assertSame('started', $resumed['attempt']['status']);
                $this->assertCount(18, $resumed['manifest']['items']);
                $this->assertSame($expectedAnswers, $resumed['answers']);
            }
        }

        $finalized = ll_tools_lms_assignment_finalize_attempt($attemptUuid, $fixture['learner']);
        $this->assertIsArray($finalized);
        $this->assertSame(16, $finalized['grade']['score_given']);
        $this->assertSame(18, $finalized['grade']['score_maximum']);
        $this->assertSame('88.8889', $finalized['grade']['points_given']);
        $this->assertSame('100.0000', $finalized['grade']['points_maximum']);
        $limit = static fn() => 15;
        add_filter('ll_tools_lms_assignment_manifest_item_limit', $limit);
        try {
            $revisionInput = ll_tools_lms_assignment_normalize_revision_input(['manifest' => $manifest]);
            $this->assertWPError($revisionInput);
            $this->assertSame('assignment_manifest_item_count', $revisionInput->get_error_code());
            $state = ll_tools_lms_assignment_player_state($assignment['assignment_uuid'], $fixture['learner']);
        } finally {
            remove_filter('ll_tools_lms_assignment_manifest_item_limit', $limit);
        }
        $this->assertSame($expectedAnswers, $state['answers']);
        $this->assertSame('finalized', $state['attempt']['status']);
    }

    public function test_full_lesson_above_the_assignment_limit_creates_no_partial_draft(): void
    {
        global $wpdb;
        $fixture = $this->fixture(18);
        wp_set_current_user($fixture['teacher']);
        $limit = static fn() => 17;
        add_filter('ll_tools_lms_assignment_manifest_item_limit', $limit);
        try {
            $result = ll_tools_lms_assignment_create_from_category(
                $fixture['class'], $fixture['category'], [], $fixture['teacher'], false, true
            );
            $this->assertWPError($result);
            $this->assertSame('assignment_lesson_too_large', $result->get_error_code());
            $tables = ll_tools_lms_assignment_table_names();
            $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tables['assignments']} WHERE class_id = %d",
                $fixture['class']
            )));
        } finally {
            remove_filter('ll_tools_lms_assignment_manifest_item_limit', $limit);
        }
    }

    public function test_full_lesson_with_an_unusable_authored_choice_fails_instead_of_omitting_the_question(): void
    {
        $fixture = $this->fixture(18);
        wp_set_current_user($fixture['teacher']);
        $tooLongToPresent = str_repeat('x', 4097);
        update_post_meta($fixture['words'][0], LL_TOOLS_SPECIFIC_WRONG_ANSWER_TEXTS_META_KEY, [$tooLongToPresent]);
        $result = ll_tools_lms_assignment_create_from_category(
            $fixture['class'], $fixture['category'], [], $fixture['teacher'], false, true
        );
        $this->assertWPError($result);
        $this->assertSame('assignment_options_unavailable', $result->get_error_code());
    }

    public function test_graded_text_question_uses_the_authored_wrong_answers(): void
    {
        $fixture = $this->fixture();
        wp_set_current_user($fixture['teacher']);
        update_term_meta($fixture['category'], 'll_quiz_prompt_type', 'text_translation');
        update_term_meta($fixture['category'], 'll_quiz_option_type', 'text_title');
        $word = $fixture['words'][0];
        $correct = get_the_title($word);
        $expectedWrong = ['Authored wrong answer A', 'Authored wrong answer B'];
        update_post_meta($word, LL_TOOLS_SPECIFIC_WRONG_ANSWER_TEXTS_META_KEY, [$correct, ...$expectedWrong, $expectedWrong[0]]);

        $assignment = ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category'], [], $fixture['teacher'], true);
        $this->assertIsArray($assignment);
        $revision = ll_tools_lms_assignment_get_revision((int) $assignment['current_revision_id']);
        $manifest = ll_tools_lms_assignment_revision_manifest($revision);
        $itemsByWord = array_combine(array_column(array_column($manifest['items'], 'vocabulary'), 'word_id'), $manifest['items']);
        $options = $itemsByWord[$word]['options'];
        $wrong = array_filter($options, static fn($option) => !$option['correct']);
        $this->assertEqualsCanonicalizing($expectedWrong, array_column(array_column($wrong, 'presentation'), 'text'));
        $this->assertSame([$correct], array_column(array_column(array_filter($options, static fn($option) => $option['correct']), 'presentation'), 'text'));
    }

    public static function authoredAudioSupportQuestionCounts(): array
    {
        return ['below the short limit' => [5], 'above the short limit' => [16]];
    }

    #[DataProvider('authoredAudioSupportQuestionCounts')]
    public function test_authored_audio_support_cards_are_only_choices_for_their_own_graded_questions(int $questionCount): void
    {
        $fixture = $this->fixture($questionCount + 2);
        $questions = array_slice($fixture['words'], 0, $questionCount);
        $support = array_slice($fixture['words'], $questionCount);
        update_term_meta($fixture['category'], 'll_quiz_prompt_type', 'image');
        update_term_meta($fixture['category'], 'll_quiz_option_type', 'text_audio');
        if (!term_exists('isolation', 'recording_type')) {
            $this->assertIsArray(wp_insert_term('Isolation', 'recording_type', ['slug' => 'isolation']));
        }
        $audioPaths = [];
        foreach ($fixture['words'] as $wordId) {
            $audioId = self::factory()->post->create([
                'post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $wordId,
                'post_title' => 'Graded answer recording',
            ]);
            $audioPaths[$wordId] = '/wp-content/uploads/assignment-choice-' . $audioId . '.mp3';
            update_post_meta($audioId, 'audio_file_path', $audioPaths[$wordId]);
            wp_set_object_terms($audioId, ['isolation'], 'recording_type');
        }
        foreach ($questions as $wordId) {
            $attachmentId = self::factory()->post->create([
                'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/jpeg',
            ]);
            update_post_meta($attachmentId, '_wp_attached_file', '2026/12/assignment-question-' . $wordId . '.jpg');
            $this->assertNotFalse(set_post_thumbnail($wordId, $attachmentId));
        }
        $authored = [$questions[0] => $support[0], $questions[1] => $support[1]];
        foreach ($authored as $questionId => $supportId) {
            update_post_meta($questionId, LL_TOOLS_SPECIFIC_WRONG_ANSWERS_META_KEY, [$supportId]);
        }
        delete_post_meta($support[0], 'translation');
        delete_post_meta($support[0], 'word_translation');
        ll_tools_rebuild_specific_wrong_answer_owner_map();
        $ownerScope = ll_tools_get_specific_wrong_answer_owner_scope($support);
        $this->assertTrue($ownerScope['complete']);
        foreach ($authored as $questionId => $supportId) {
            $this->assertSame([$questionId], $ownerScope['owner_map'][$supportId]);
        }
        ll_tools_reset_word_practice_recording_types_request_cache();
        wp_set_current_user($fixture['teacher']);

        foreach ([false, true] as $fullLesson) {
            $assignment = ll_tools_lms_assignment_create_from_category(
                $fixture['class'], $fixture['category'], [], $fixture['teacher'], !$fullLesson, $fullLesson
            );
            $this->assertIsArray($assignment, is_wp_error($assignment) ? $assignment->get_error_message() : '');
            $revision = ll_tools_lms_assignment_get_revision((int) $assignment['current_revision_id']);
            $manifest = ll_tools_lms_assignment_revision_manifest($revision);
            $this->assertIsArray($manifest);
            $wordIds = array_column(array_column($manifest['items'], 'vocabulary'), 'word_id');
            $this->assertEqualsCanonicalizing($fullLesson ? $questions : array_slice($questions, 0, 15), $wordIds);
            foreach ($manifest['items'] as $item) {
                $wordId = $item['vocabulary']['word_id'];
                $this->assertNotSame('', $item['prompt']['image']);
                $wrong = array_values(array_filter($item['options'], static fn($option) => !$option['correct']));
                $wrongAudio = array_map(
                    static fn($option) => wp_parse_url($option['presentation']['audio'], PHP_URL_PATH),
                    $wrong
                );
                if (isset($authored[$wordId])) {
                    $this->assertSame([$audioPaths[$authored[$wordId]]], $wrongAudio);
                    if ($authored[$wordId] === $support[0]) {
                        $this->assertSame(get_the_title($support[0]), $wrong[0]['presentation']['text']);
                    }
                } else {
                    foreach ($support as $supportId) {
                        $this->assertNotContains($audioPaths[$supportId], $wrongAudio);
                    }
                }
            }
        }
    }

    public function test_server_answers_project_exact_word_progress_once_and_best_grade_is_separate(): void
    {
        global $wpdb;
        $fixture = $this->fixture();
        wp_set_current_user($fixture['teacher']);
        $assignment = ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category'], ['grade_policy' => 'best', 'attempt_limit' => 2]);
        $this->assertIsArray($assignment);
        $this->assertTrue(ll_tools_lms_assignment_publish((int) $assignment['id'], $fixture['teacher']));
        wp_set_current_user($fixture['learner']);
        $started = ll_tools_lms_assignment_start_attempt((int) $assignment['id'], $fixture['learner']);
        $this->assertIsArray($started);
        $resumed = ll_tools_lms_assignment_start_attempt((int) $assignment['id'], $fixture['learner']);
        $this->assertSame($started['attempt']['attempt_uuid'], $resumed['attempt']['attempt_uuid']);
        $manifest = ll_tools_lms_assignment_revision_manifest(ll_tools_lms_assignment_get_revision((int) $assignment['current_revision_id']));
        foreach ($manifest['items'] as $index => $item) {
            $option = $this->optionKey($item, $index < 4);
            $answer_uuid = wp_generate_uuid4();
            $answer = ll_tools_lms_assignment_submit_answer($started['attempt']['attempt_uuid'], $answer_uuid, $item['key'], $option, $fixture['learner']);
            $this->assertIsArray($answer);
            $replay = ll_tools_lms_assignment_submit_answer($started['attempt']['attempt_uuid'], $answer_uuid, $item['key'], $option, $fixture['learner']);
            $this->assertTrue($replay['replayed']);
            $row = $this->wordRow($fixture['learner'], $item['vocabulary']['word_id']);
            $this->assertSame(1, (int) $row['total_coverage']);
            $this->assertSame($index < 4 ? 1 : 0, (int) $row['correct_clean']);
            $this->assertSame($index < 4 ? 0 : 1, (int) $row['incorrect']);
            $this->assertSame('', (string) $row['practice_correct_recording_types']);
        }
        $finalized = ll_tools_lms_assignment_finalize_attempt($started['attempt']['attempt_uuid'], $fixture['learner']);
        $this->assertIsArray($finalized);
        $this->assertSame(4, $finalized['grade']['score_given']);
        $state = ll_tools_lms_assignment_player_state($assignment['assignment_uuid'], $fixture['learner']);
        $this->assertCount(5, $state['answers']);
        $this->assertSame('finalized', $state['attempt']['status']);
        $second = ll_tools_lms_assignment_start_attempt((int) $assignment['id'], $fixture['learner']);
        $this->assertIsArray($second);
        $this->assertNotSame($started['attempt']['attempt_uuid'], $second['attempt']['attempt_uuid']);
        foreach ($manifest['items'] as $item) {
            $this->assertIsArray(ll_tools_lms_assignment_submit_answer($second['attempt']['attempt_uuid'], wp_generate_uuid4(), $item['key'], $this->optionKey($item, false), $fixture['learner']));
            $this->assertSame(2, (int) $this->wordRow($fixture['learner'], $item['vocabulary']['word_id'])['total_coverage']);
        }
        $finalized_second = ll_tools_lms_assignment_finalize_attempt($second['attempt']['attempt_uuid'], $fixture['learner']);
        $this->assertSame(0, $finalized_second['attempt']['score_given']);
        $this->assertSame(4, $finalized_second['grade']['score_given']);
        $progress_tables = ll_tools_user_progress_table_names();
        $this->assertSame(20, (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$progress_tables['events']} WHERE user_id=%d AND event_uuid LIKE 'lms-%%'", $fixture['learner'])));
    }

    public function test_progress_failure_rolls_back_answer_and_retry_uses_original_first_answer(): void
    {
        global $wpdb;
        $fixture = $this->fixture();
        wp_set_current_user($fixture['teacher']);
        $assignment = ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category']);
        $this->assertIsArray($assignment);
        $this->assertTrue(ll_tools_lms_assignment_publish((int) $assignment['id'], $fixture['teacher']));
        wp_set_current_user($fixture['learner']);
        $started = ll_tools_lms_assignment_start_attempt((int) $assignment['id'], $fixture['learner']);
        $manifest = ll_tools_lms_assignment_revision_manifest(ll_tools_lms_assignment_get_revision((int) $assignment['current_revision_id']));
        $item = $manifest['items'][0];
        $uuid = wp_generate_uuid4();
        $table = ll_tools_user_progress_table_names()['words'];
        $fault = static function (string $sql) use ($table): string {
            return stripos($sql, 'INSERT INTO') === 0 && strpos($sql, $table) !== false ? 'INSERT INTO ll_assignment_test_missing_table (invalid) VALUES (1)' : $sql;
        };
        add_filter('query', $fault);
        $old = $wpdb->suppress_errors(true);
        try {
            $this->assertWPError(ll_tools_lms_assignment_submit_answer($started['attempt']['attempt_uuid'], $uuid, $item['key'], $this->optionKey($item, true), $fixture['learner']));
        } finally { remove_filter('query', $fault); $wpdb->suppress_errors($old); }
        $tables = ll_tools_lms_assignment_table_names();
        $attempt = ll_tools_lms_assignment_get_attempt($started['attempt']['attempt_uuid']);
        $this->assertSame(0, (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tables['answers']} WHERE attempt_id=%d", (int) $attempt['id'])));
        $retry = ll_tools_lms_assignment_submit_answer($started['attempt']['attempt_uuid'], $uuid, $item['key'], $this->optionKey($item, true), $fixture['learner']);
        $this->assertIsArray($retry);
        $this->assertFalse($retry['replayed']);
        $this->assertSame(1, (int) $this->wordRow($fixture['learner'], $item['vocabulary']['word_id'])['correct_clean']);
    }

    public function test_audio_assignment_credits_only_the_chosen_recording_aspect(): void
    {
        global $wpdb;
        $fixture = $this->fixture();
        update_term_meta($fixture['category'], 'll_quiz_prompt_type', 'audio');
        foreach (['isolation', 'question'] as $type) {
            if (!term_exists($type, 'recording_type')) {
                $this->assertIsArray(wp_insert_term(ucfirst($type), 'recording_type', ['slug' => $type]));
            }
            foreach ($fixture['words'] as $word_id) {
                $audio_id = self::factory()->post->create([
                    'post_type' => 'word_audio', 'post_status' => 'publish',
                    'post_parent' => $word_id, 'post_title' => $type . ' recording',
                ]);
                update_post_meta($audio_id, 'audio_file_path', '/wp-content/uploads/assignment-' . $audio_id . '.mp3');
                wp_set_object_terms($audio_id, [$type], 'recording_type');
            }
        }
        ll_tools_reset_word_practice_recording_types_request_cache();
        wp_set_current_user($fixture['teacher']);
        $assignment = ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category']);
        $this->assertIsArray($assignment);
        $this->assertTrue(ll_tools_lms_assignment_publish((int) $assignment['id'], $fixture['teacher']));
        $manifest = ll_tools_lms_assignment_revision_manifest(ll_tools_lms_assignment_get_revision((int) $assignment['current_revision_id']));
        $item = $manifest['items'][0];
        $selected_type = $item['vocabulary']['recording_type'];
        $this->assertNotSame('', $item['prompt']['audio']);
        $this->assertContains($selected_type, ['isolation', 'question']);
        $this->assertSame(['question', 'isolation'], $item['vocabulary']['available_recording_types']);
        wp_set_current_user($fixture['learner']);
        $attempt = ll_tools_lms_assignment_start_attempt((int) $assignment['id'], $fixture['learner']);
        $this->assertIsArray($attempt);
        $uuid = wp_generate_uuid4();
        $this->assertIsArray(ll_tools_lms_assignment_submit_answer($attempt['attempt']['attempt_uuid'], $uuid, $item['key'], $this->optionKey($item, true), $fixture['learner']));
        $row = $this->wordRow($fixture['learner'], $item['vocabulary']['word_id']);
        $this->assertSame(['question', 'isolation'], ll_tools_decode_practice_recording_types($row['practice_required_recording_types']));
        $this->assertSame([$selected_type], ll_tools_decode_practice_recording_types($row['practice_correct_recording_types']));
        $this->assertSame(1, (int) $row['correct_clean']);
        $this->assertSame(1, (int) $row['stage'], 'The ordinary answer gets one practice step, without invented audio timing bonuses.');
        $this->assertSame(1, (int) $row['coverage_practice']);
        $this->assertSame(0, (int) $row['coverage_listening']);
        $this->assertSame(0, (int) $row['coverage_self_check']);
        $table = ll_tools_user_progress_table_names()['events'];
        $payload = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT payload_json FROM {$table} WHERE user_id=%d AND word_id=%d AND event_type='word_outcome' ORDER BY id DESC LIMIT 1", $fixture['learner'], $item['vocabulary']['word_id'])), true);
        $this->assertSame('lms_assignment', $payload['event_source']);
        $this->assertSame($selected_type, $payload['recording_type']);
        $this->assertArrayNotHasKey('speaking_game_bucket', $payload);
        $this->assertArrayNotHasKey('audio_duration_ms', $payload);
        $this->assertTrue(ll_tools_lms_assignment_submit_answer($attempt['attempt']['attempt_uuid'], $uuid, $item['key'], $this->optionKey($item, true), $fixture['learner'])['replayed']);
        $this->assertSame(1, (int) $this->wordRow($fixture['learner'], $item['vocabulary']['word_id'])['coverage_practice']);
    }

    public function test_erasure_fence_rejects_answer_without_progress_or_attempt_mutation(): void
    {
        $fixture = $this->fixture();
        wp_set_current_user($fixture['teacher']);
        $assignment = ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category']);
        $this->assertIsArray($assignment);
        $this->assertTrue(ll_tools_lms_assignment_publish((int) $assignment['id'], $fixture['teacher']));
        wp_set_current_user($fixture['learner']);
        $started = ll_tools_lms_assignment_start_attempt((int) $assignment['id'], $fixture['learner']);
        $manifest = ll_tools_lms_assignment_revision_manifest(ll_tools_lms_assignment_get_revision((int) $assignment['current_revision_id']));
        $item = $manifest['items'][0];
        $lease = ll_tools_privacy_begin_user_lms_erasure($fixture['learner'], 'assignment-experience-test');
        $this->assertIsString($lease);
        $this->assertNotSame('', $lease);
        $answer = ll_tools_lms_assignment_submit_answer($started['attempt']['attempt_uuid'], wp_generate_uuid4(), $item['key'], $this->optionKey($item, true), $fixture['learner']);
        $this->assertWPError($answer);
        $this->assertWPError(ll_tools_lms_assignment_player_state($assignment['assignment_uuid'], $fixture['learner']));
        delete_option(ll_tools_privacy_user_lms_erasure_option_name($fixture['learner']));
        $this->assertIsArray(ll_tools_lms_assignment_submit_answer($started['attempt']['attempt_uuid'], wp_generate_uuid4(), $item['key'], $this->optionKey($item, true), $fixture['learner']));
    }

    public function test_teacher_can_author_from_a_viewable_class_wordset_managed_by_someone_else_in_admin(): void
    {
        $fixture = $this->fixture();
        $other = self::factory()->user->create(['role' => 'll_tools_teacher']);
        update_term_meta($fixture['wordset'], 'manager_user_id', $other);
        wp_set_current_user($fixture['teacher']);
        $screen = get_current_screen();
        set_current_screen('dashboard');
        try {
            $visible_in_manager_picker = get_terms(['taxonomy' => 'wordset', 'include' => [$fixture['wordset']], 'fields' => 'ids', 'hide_empty' => false]);
            $this->assertSame([], $visible_in_manager_picker);
            $assignment = ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category']);
            $this->assertIsArray($assignment);
            $this->assertSame($fixture['wordset'], (int) $assignment['wordset_id']);
            wp_set_current_user($other);
            $this->assertWPError(ll_tools_lms_assignment_create_from_category($fixture['class'], $fixture['category']));
        } finally {
            if ($screen) { set_current_screen($screen); } else { unset($GLOBALS['current_screen']); }
        }
    }

    private function fixture(int $wordCount = 5): array
    {
        $suffix = strtolower(wp_generate_password(8, false, false));
        $teacher = self::factory()->user->create(['role' => 'll_tools_teacher']);
        $learner = self::factory()->user->create(['role' => 'll_tools_learner']);
        $wordset = wp_insert_term('Assignment experience ' . $suffix, 'wordset');
        $category = wp_insert_term('Experience category ' . $suffix, 'word-category');
        $this->assertIsArray($wordset);
        $this->assertIsArray($category);
        $wordset_id = (int) $wordset['term_id'];
        $category_id = (int) $category['term_id'];
        ll_tools_set_category_wordset_owner($category_id, $wordset_id);
        update_term_meta($category_id, 'll_quiz_prompt_type', 'text_title');
        update_term_meta($category_id, 'll_quiz_option_type', 'text_translation');
        $words = [];
        for ($i = 1; $i <= $wordCount; $i++) {
            $id = self::factory()->post->create(['post_type' => 'words', 'post_status' => 'publish', 'post_title' => 'Hebrew ' . $i . ' ' . $suffix]);
            wp_set_post_terms($id, [$wordset_id], 'wordset');
            wp_set_post_terms($id, [$category_id], 'word-category');
            update_post_meta($id, 'translation', 'Meaning ' . $i);
            update_post_meta($id, 'word_translation', 'Meaning ' . $i);
            $words[] = $id;
        }
        $class = ll_tools_teacher_class_create($teacher, 'Experience class ' . $suffix, $wordset_id);
        $this->assertIsInt($class);
        $this->assertTrue(ll_tools_teacher_class_add_student($class, $learner));
        return ['teacher' => $teacher, 'learner' => $learner, 'class' => $class, 'wordset' => $wordset_id, 'category' => $category_id, 'words' => $words];
    }

    private function optionKey(array $item, bool $correct): string
    {
        foreach ($item['options'] as $option) { if ($option['correct'] === $correct) { return $option['key']; } }
        throw new RuntimeException('Missing fixture option');
    }

    private function wordRow(int $user_id, int $word_id): array
    {
        global $wpdb;
        $table = ll_tools_user_progress_table_names()['words'];
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE user_id=%d AND word_id=%d", $user_id, $word_id), ARRAY_A);
        $this->assertIsArray($row);
        return $row;
    }
}
