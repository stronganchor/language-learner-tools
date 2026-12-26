<?php
declare(strict_types=1);

final class SelfCheckReferenceTest extends LL_Tools_TestCase
{
    public function test_only_the_same_public_isolation_recording_can_supply_audio_and_reviewed_transcription(): void
    {
        $reviewed = $this->word('Written label');
        $pending = $this->word('Pending');
        $intro = $this->word('Intro only');
        $blank = $this->word('Blank transcript');
        $missing = $this->word('Missing audio');
        $hidden = $this->word('Hidden recording');
        $legacy = $this->word('Legacy isolation');

        $this->clip($reviewed, 'good', ['recording_text' => 'Reviewed spelling.', 'recording_ipa' => 'rewɪwd']);
        $this->clip($reviewed, 'newer-pending', [
            'recording_text' => 'Unreviewed spelling',
            'recording_ipa' => 'nuwər',
            'll_auto_transcription_review_fields' => ['recording_text' => true, 'recording_ipa' => true],
        ]);
        $this->clip($pending, 'needs-review', [
            'recording_ipa' => 'pɛndɪŋ',
            'll_auto_transcription_needs_review' => '1',
        ]);
        $this->clip($intro, 'introduction', ['recording_text' => 'Reviewed introduction'], 'introduction');
        $this->clip($intro, 'no-transcript', []);
        $this->clip($blank, 'white-space', ['recording_text' => " \t "]);
        $missing_id = $this->clip($missing, 'missing-audio', ['recording_text' => 'Reviewed but missing audio']);
        delete_post_meta($missing_id, 'audio_file_path');
        $this->clip($hidden, 'hidden', ['recording_text' => 'Hidden'], 'isolation', ['post_password' => 'private']);
        $this->clip($hidden, 'draft', ['recording_text' => 'Draft'], 'isolation', ['post_status' => 'draft']);
        $this->clip($legacy, 'legacy', [
            'recording_type' => 'isolation',
            'recording_ipa' => 'lɛgəsi',
        ], '');

        $ids = [$reviewed, $pending, $intro, $blank, $missing, $hidden, $legacy];
        $references = ll_tools_get_self_check_reference_map($ids, $complete);
        $this->assertTrue($complete);
        $this->assertSame([$reviewed, $legacy], array_keys($references));
        $this->assertSame([
            'url' => site_url('/wp-content/uploads/good.mp3'),
            'text' => 'Reviewed spelling',
            'recording_ipa' => 'rewɪwd',
        ], $references[$reviewed]);
        $this->assertSame([$reviewed, $legacy], ll_tools_get_self_check_reference_word_ids($ids, $complete));

        $rows = ll_tools_add_self_check_references([
            ['id' => $legacy, 'title' => 'Legacy written title'],
            ['id' => $pending, 'title' => 'Pending', 'self_check_reference' => ['url' => 'cached', 'text' => 'stale']],
        ]);
        $this->assertSame([
            'url' => site_url('/wp-content/uploads/legacy.mp3'),
            'text' => 'Legacy written title',
        ], $rows[0]['self_check_reference']);
        $this->assertArrayNotHasKey('self_check_reference', $rows[1]);
    }

    public function test_pending_review_changes_are_visible_on_the_same_cached_quiz_rows(): void
    {
        $word = $this->word('Spelling');
        $clip = $this->clip($word, 'reference', ['recording_text' => 'Spelling']);
        $base_rows = [['id' => $word, 'title' => 'Spelling']];

        $previous_rows = ll_tools_add_self_check_references($base_rows);
        $this->assertArrayHasKey('self_check_reference', $previous_rows[0]);

        update_post_meta($clip, 'll_auto_transcription_review_fields', ['recording_text' => true]);
        $updated_rows = ll_tools_add_self_check_references($previous_rows);
        $this->assertArrayNotHasKey('self_check_reference', $updated_rows[0]);
        $this->assertSame([], ll_tools_get_self_check_reference_word_ids([$word]));

        delete_post_meta($clip, 'll_auto_transcription_review_fields');
        $this->assertSame($previous_rows, ll_tools_add_self_check_references($updated_rows));
    }

    public function test_an_older_reviewed_pronunciation_keeps_spoken_scoring_available(): void
    {
        $word = $this->word('Written label');
        $this->clip($word, 'older-pronunciation', ['recording_ipa' => 'ɔldər'], 'isolation', [
            'post_date' => '2023-06-01 12:00:00',
        ]);
        $this->clip($word, 'newer-spelling', ['recording_text' => 'Reviewed spelling'], 'isolation', [
            'post_date' => '2024-06-01 12:00:00',
        ]);

        $before = ll_tools_get_self_check_reference_map([$word])[$word];
        $this->assertSame('ɔldər', $before['recording_ipa']);
        $this->assertSame(site_url('/wp-content/uploads/older-pronunciation.mp3'), $before['url']);

        $this->clip($word, 'confirmed', ['recording_text' => 'Confirmed spelling', 'recording_ipa' => 'kənfɜrmd']);
        $after = ll_tools_get_self_check_reference_map([$word])[$word];
        $this->assertSame('Confirmed spelling', $after['text']);
        $this->assertSame('kənfɜrmd', $after['recording_ipa']);
        $this->assertSame(site_url('/wp-content/uploads/confirmed.mp3'), $after['url']);
    }

    public function test_timed_self_check_keeps_short_compounds_and_skips_long_recordings(): void
    {
        $short = $this->word('Longer descriptive label in English');
        $expression = $this->word('Short expression');
        $long = $this->word('Grammar example');
        $ipa_only = $this->word('Sentence');
        $this->clip($short, 'compound', ['recording_text' => "Sırkê\u{00A0}angwır!", 'recording_ipa' => 'sɯrke aŋwɯr']);
        $this->clip($expression, 'three-words', ['recording_text' => 'Mı fahm nıke.']);
        $this->clip($short, 'sentence-alternate', [
            'recording_text' => 'Howk bıdên wışk nıbin.',
            'recording_ipa' => 'howk bɯden wɯʃk nɯbin',
        ]);
        $this->clip($long, 'long-text', ['recording_text' => "Howk bıdên\u{00A0}wışk nıbin.", 'recording_ipa' => 'howk']);
        $this->clip($ipa_only, 'long-pronunciation', ['recording_ipa' => '[ howk bɯden wɯʃk nɯbin ]']);

        $ids = [$short, $expression, $long, $ipa_only];
        $this->assertSame([$short, $expression], ll_tools_get_self_check_reference_word_ids($ids, $complete));
        $this->assertTrue($complete);
        $rows = ll_tools_add_self_check_references([
            ['id' => $short],
            ['id' => $long, 'audio' => 'practice.mp3', 'self_check_reference' => ['url' => 'cached', 'text' => 'stale']],
            ['id' => $ipa_only],
        ]);
        $this->assertSame(site_url('/wp-content/uploads/compound.mp3'), $rows[0]['self_check_reference']['url']);
        $this->assertSame("Sırkê\u{00A0}angwır", $rows[0]['self_check_reference']['text']);
        $this->assertSame('practice.mp3', $rows[1]['audio']);
        $this->assertArrayNotHasKey('self_check_reference', $rows[1]);
        $this->assertArrayNotHasKey('self_check_reference', $rows[2]);
    }

    private function word(string $title): int
    {
        return (int) self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => $title,
        ]);
    }

    private function clip(int $word, string $name, array $metadata, string $type = 'isolation', array $post = []): int
    {
        $clip = (int) self::factory()->post->create($post + [
            'post_type' => 'word_audio',
            'post_status' => 'publish',
            'post_parent' => $word,
        ]);
        if ($type !== '') {
            wp_set_object_terms($clip, [$type], 'recording_type');
        }
        foreach ($metadata + ['audio_file_path' => '/wp-content/uploads/' . $name . '.mp3'] as $key => $value) {
            update_post_meta($clip, $key, $value);
        }
        return $clip;
    }
}
