<?php
declare(strict_types=1);

final class ExternalCsvBundleImportTest extends LL_Tools_TestCase
{
    private const ONE_PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAoMBgQf4xX0AAAAASUVORK5CYII=';
    private const TINY_MP3_BYTES = "ID3\x03\x00\x00\x00\x00\x00\x15TIT2\x00\x00\x00\x05\x00\x00\x03Test";

    private function createExternalZip(array $filesByPath): string
    {
        $zip_path = wp_normalize_path(trailingslashit(sys_get_temp_dir()) . 'll-tools-external-import-' . wp_generate_password(10, false, false) . '.zip');
        @unlink($zip_path);

        $zip = new ZipArchive();
        $opened = $zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $this->assertTrue($opened === true);

        foreach ($filesByPath as $path => $contents) {
            $this->assertTrue($zip->addFromString((string) $path, (string) $contents));
        }

        $this->assertTrue($zip->close());
        $this->assertFileExists($zip_path);

        return $zip_path;
    }

    private function findWordIdByTitleAndCategory(string $title, int $category_id): int
    {
        $posts = get_posts([
            'post_type' => 'words',
            'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
            'posts_per_page' => -1,
            'tax_query' => [[
                'taxonomy' => 'word-category',
                'field' => 'term_id',
                'terms' => [$category_id],
            ]],
        ]);

        foreach ($posts as $post) {
            if ($post instanceof WP_Post && (string) $post->post_title === $title) {
                return (int) $post->ID;
            }
        }

        return 0;
    }

    private function findWordIdsByTitleAndCategory(string $title, int $category_id): array
    {
        $posts = get_posts([
            'post_type' => 'words',
            'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
            'posts_per_page' => -1,
            'orderby' => 'ID',
            'order' => 'ASC',
            'tax_query' => [[
                'taxonomy' => 'word-category',
                'field' => 'term_id',
                'terms' => [$category_id],
            ]],
        ]);

        $ids = [];
        foreach ($posts as $post) {
            if ($post instanceof WP_Post && (string) $post->post_title === $title) {
                $ids[] = (int) $post->ID;
            }
        }

        return $ids;
    }

    private function getSpecificWrongIdsForWord(int $word_id): array
    {
        if ($word_id <= 0) {
            return [];
        }

        if (function_exists('ll_tools_get_word_specific_wrong_answer_ids')) {
            $ids = ll_tools_get_word_specific_wrong_answer_ids($word_id);
            sort($ids, SORT_NUMERIC);
            return array_values(array_map('intval', $ids));
        }

        $raw = get_post_meta($word_id, '_ll_specific_wrong_answer_ids', true);
        $ids = array_values(array_filter(array_map('intval', (array) $raw), static function ($id): bool {
            return $id > 0;
        }));
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private function getSpecificWrongTextsForWord(int $word_id): array
    {
        if ($word_id <= 0) {
            return [];
        }

        if (function_exists('ll_tools_get_word_specific_wrong_answer_texts')) {
            return array_values(array_map('strval', ll_tools_get_word_specific_wrong_answer_texts($word_id)));
        }

        $raw = get_post_meta($word_id, '_ll_specific_wrong_answer_texts', true);
        $texts = array_values(array_filter(array_map('strval', (array) $raw), static function (string $text): bool {
            return trim($text) !== '';
        }));

        return $texts;
    }

    private function getWordTitlesForIds(array $word_ids): array
    {
        $titles = [];
        foreach ((array) $word_ids as $word_id_raw) {
            $word_id = (int) $word_id_raw;
            if ($word_id <= 0) {
                continue;
            }
            $title = (string) get_the_title($word_id);
            if ($title !== '') {
                $titles[] = $title;
            }
        }
        return $titles;
    }

    private function getWordAudioPathsForWord(int $word_id): array
    {
        if ($word_id <= 0) {
            return [];
        }

        $audio_posts = get_posts([
            'post_type' => 'word_audio',
            'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
            'post_parent' => $word_id,
            'posts_per_page' => -1,
            'orderby' => 'ID',
            'order' => 'ASC',
        ]);

        $paths = [];
        foreach ($audio_posts as $audio_post) {
            if (!($audio_post instanceof WP_Post)) {
                continue;
            }
            $path = (string) get_post_meta((int) $audio_post->ID, 'audio_file_path', true);
            if ($path !== '') {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    private function getEffectiveCategoryIdForWordset(WP_Term $term, int $wordset_id): int
    {
        $term_id = (int) $term->term_id;
        if ($term_id <= 0) {
            return 0;
        }

        if (function_exists('ll_tools_get_effective_category_id_for_wordset')) {
            return max(0, (int) ll_tools_get_effective_category_id_for_wordset($term_id, $wordset_id, true));
        }

        return $term_id;
    }

    private function findQuizPageIdByCategoryId(int $category_id): int
    {
        if ($category_id <= 0) {
            return 0;
        }

        $pages = get_posts([
            'post_type' => ll_tools_get_quiz_page_post_types(true),
            'post_status' => ['publish', 'draft', 'pending', 'private'],
            'posts_per_page' => 1,
            'meta_key' => LL_TOOLS_QUIZ_PAGE_CATEGORY_META,
            'meta_value' => (string) $category_id,
            'fields' => 'ids',
        ]);

        if (!empty($pages)) {
            return (int) $pages[0];
        }

        return 0;
    }

    public function test_preview_accepts_external_csv_images_zip_without_data_json(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $category_name = 'Preview External Category ' . wp_generate_password(6, false, false);
        $csv = "quiz,image,correct answer\n";
        $csv .= $category_name . ",sample.jpg,Sample\n";

        $png = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($png);

        $zip_path = $this->createExternalZip([
            'external.csv' => $csv,
            'images/sample.webp' => $png,
        ]);

        try {
            $preview = ll_tools_read_import_preview_from_zip($zip_path);
            $this->assertFalse(is_wp_error($preview), is_wp_error($preview) ? $preview->get_error_message() : '');
            $this->assertIsArray($preview);
            $this->assertIsArray($preview['payload']);
            $this->assertIsArray($preview['preview']);

            $payload = $preview['payload'];
            $summary = $preview['preview']['summary'];

            $this->assertSame('category_full', (string) ($payload['bundle_type'] ?? ''));
            $this->assertCount(1, (array) ($payload['categories'] ?? []));
            $this->assertCount(1, (array) ($payload['words'] ?? []));
            $this->assertSame(1, (int) ($summary['categories'] ?? 0));
            $this->assertSame(1, (int) ($summary['words'] ?? 0));
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_preview_rejects_external_csv_rows_before_payload_hydration(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $csv = "quiz,prompt_text,correct_answer\n";
        for ($index = 1; $index <= 5; $index++) {
            $csv .= "Guarded Category,Prompt {$index},Answer {$index}\n";
        }
        $zip_path = $this->createExternalZip(['external.csv' => $csv]);
        $row_limit = static function (): int {
            return 3;
        };
        add_filter('ll_tools_import_external_preview_max_csv_rows', $row_limit);

        try {
            $preview = ll_tools_read_import_preview_from_zip($zip_path);
            $this->assertWPError($preview);
            $this->assertSame('ll_tools_import_external_preview_too_many_rows', $preview->get_error_code());
        } finally {
            remove_filter('ll_tools_import_external_preview_max_csv_rows', $row_limit);
            @unlink($zip_path);
        }
    }

    public function test_preview_rejects_external_media_count_before_extraction(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $png = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($png);
        $zip_path = $this->createExternalZip([
            'external.csv' => "quiz,image,correct answer\nGuarded Category,one.png,One\n",
            'images/one.png' => $png,
            'images/two.png' => $png,
            'images/three.png' => $png,
        ]);
        $media_limit = static function (): int {
            return 2;
        };
        add_filter('ll_tools_import_external_preview_max_media_files', $media_limit);

        try {
            $preview = ll_tools_read_import_preview_from_zip($zip_path);
            $this->assertWPError($preview);
            $this->assertSame('ll_tools_import_external_preview_too_many_media_files', $preview->get_error_code());
        } finally {
            remove_filter('ll_tools_import_external_preview_max_media_files', $media_limit);
            @unlink($zip_path);
        }
    }

    public function test_import_processes_external_csv_images_bundle_and_maps_wrong_answers(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $animals_name = 'Animals External ' . wp_generate_password(6, false, false);
        $fruits_name = 'Fruits External ' . wp_generate_password(6, false, false);

        $image_to_text_csv = "quiz,image file,correct answer,wrong answer 1,wrong answer 2\n";
        $image_to_text_csv .= $animals_name . ",cat.jpg,Cat,Dog,Bird\n";
        $image_to_text_csv .= $animals_name . ",dog.jpg,Dog,Cat,\n";
        $image_to_text_csv .= $animals_name . ",bird.jpg,Bird,Cat,Dog\n";

        $text_to_image_csv = "quiz,image,correct answer\n";
        $text_to_image_csv .= $fruits_name . ",apple.jpg,Apple\n";

        $png = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($png);

        $zip_path = $this->createExternalZip([
            'image-to-text.csv' => $image_to_text_csv,
            'text-to-image.csv' => $text_to_image_csv,
            'images/cat.webp' => $png,
            'images/dog.webp' => $png,
            'images/bird.webp' => $png,
            'images/apple.webp' => $png,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $animals_term = get_term_by('name', $animals_name, 'word-category');
            $fruits_term = get_term_by('name', $fruits_name, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $animals_term);
            $this->assertInstanceOf(WP_Term::class, $fruits_term);
            $animals_category_id = $this->getEffectiveCategoryIdForWordset($animals_term, $wordset_id);
            $fruits_category_id = $this->getEffectiveCategoryIdForWordset($fruits_term, $wordset_id);

            $this->assertSame('image', (string) get_term_meta($animals_category_id, 'll_quiz_prompt_type', true));
            $this->assertSame('text_title', (string) get_term_meta($animals_category_id, 'll_quiz_option_type', true));
            $this->assertSame('text_title', (string) get_term_meta($fruits_category_id, 'll_quiz_prompt_type', true));
            $this->assertSame('image', (string) get_term_meta($fruits_category_id, 'll_quiz_option_type', true));

            $cat_word_id = $this->findWordIdByTitleAndCategory('Cat', $animals_category_id);
            $dog_word_id = $this->findWordIdByTitleAndCategory('Dog', $animals_category_id);
            $bird_word_id = $this->findWordIdByTitleAndCategory('Bird', $animals_category_id);
            $apple_word_id = $this->findWordIdByTitleAndCategory('Apple', $fruits_category_id);

            $this->assertGreaterThan(0, $cat_word_id);
            $this->assertGreaterThan(0, $dog_word_id);
            $this->assertGreaterThan(0, $bird_word_id);
            $this->assertGreaterThan(0, $apple_word_id);

            $this->assertGreaterThan(0, (int) get_post_thumbnail_id($cat_word_id));
            $this->assertGreaterThan(0, (int) get_post_thumbnail_id($dog_word_id));
            $this->assertGreaterThan(0, (int) get_post_thumbnail_id($bird_word_id));
            $this->assertGreaterThan(0, (int) get_post_thumbnail_id($apple_word_id));
            $this->assertSame('Apple', (string) get_the_title($apple_word_id));
            $this->assertSame('', (string) get_post_meta($apple_word_id, 'word_translation', true));
            $this->assertSame('', (string) get_post_meta($apple_word_id, 'word_english_meaning', true));

            $cat_wrong_ids = $this->getSpecificWrongIdsForWord($cat_word_id);
            $this->assertSame([$bird_word_id, $dog_word_id], $cat_wrong_ids);

            $dog_wrong_ids = $this->getSpecificWrongIdsForWord($dog_word_id);
            $this->assertSame([$cat_word_id], $dog_wrong_ids);

            $apple_wrong_ids = $this->getSpecificWrongIdsForWord($apple_word_id);
            $this->assertSame([], $apple_wrong_ids);
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_import_processes_external_text_to_text_and_audio_to_text_csvs(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Mixed Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $text_category_name = 'Text Quiz External ' . wp_generate_password(6, false, false);
        $audio_category_name = 'Audio Quiz External ' . wp_generate_password(6, false, false);

        $text_to_text_csv = "quiz,prompt_text,correct_answer,wrong_answer_1,wrong_answer_2,wrong_answer_3\n";
        $text_to_text_csv .= $text_category_name . ",Question Cat,Cat,Dog,Bird,\n";
        $text_to_text_csv .= $text_category_name . ",Question Dog,Dog,Cat,,\n";
        $text_to_text_csv .= $text_category_name . ",Question Bird,Bird,Cat,Dog,\n";

        $audio_to_text_csv = "quiz,audio_file,correct_answer,wrong_answer_1,wrong_answer_2,wrong_answer_3\n";
        $audio_to_text_csv .= $audio_category_name . ",cat_prompt.wav,Cat,Dog,Bird,\n";
        $audio_to_text_csv .= $audio_category_name . ",dog_prompt.wav,Dog,Cat,,\n";
        $audio_to_text_csv .= $audio_category_name . ",bird_prompt.wav,Bird,Cat,Dog,\n";

        $zip_path = $this->createExternalZip([
            'text-to-text.csv' => $text_to_text_csv,
            'audio-to-text.csv' => $audio_to_text_csv,
            // Test extension drift: CSV references .wav while files are .mp3.
            'audio/cat_prompt.mp3' => self::TINY_MP3_BYTES,
            'audio/dog_prompt.mp3' => self::TINY_MP3_BYTES,
            'audio/bird_prompt.mp3' => self::TINY_MP3_BYTES,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $text_term = get_term_by('name', $text_category_name, 'word-category');
            $audio_term = get_term_by('name', $audio_category_name, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $text_term);
            $this->assertInstanceOf(WP_Term::class, $audio_term);
            $text_category_id = $this->getEffectiveCategoryIdForWordset($text_term, $wordset_id);
            $audio_category_id = $this->getEffectiveCategoryIdForWordset($audio_term, $wordset_id);

            $this->assertSame('text_translation', (string) get_term_meta($text_category_id, 'll_quiz_prompt_type', true));
            $this->assertSame('text_title', (string) get_term_meta($text_category_id, 'll_quiz_option_type', true));
            $this->assertSame('audio', (string) get_term_meta($audio_category_id, 'll_quiz_prompt_type', true));
            $this->assertSame('text_title', (string) get_term_meta($audio_category_id, 'll_quiz_option_type', true));

            $text_cat_word_id = $this->findWordIdByTitleAndCategory('Cat', $text_category_id);
            $text_dog_word_id = $this->findWordIdByTitleAndCategory('Dog', $text_category_id);
            $text_bird_word_id = $this->findWordIdByTitleAndCategory('Bird', $text_category_id);
            $audio_cat_word_id = $this->findWordIdByTitleAndCategory('Cat', $audio_category_id);
            $audio_dog_word_id = $this->findWordIdByTitleAndCategory('Dog', $audio_category_id);
            $audio_bird_word_id = $this->findWordIdByTitleAndCategory('Bird', $audio_category_id);

            $this->assertGreaterThan(0, $text_cat_word_id);
            $this->assertGreaterThan(0, $text_dog_word_id);
            $this->assertGreaterThan(0, $text_bird_word_id);
            $this->assertGreaterThan(0, $audio_cat_word_id);
            $this->assertGreaterThan(0, $audio_dog_word_id);
            $this->assertGreaterThan(0, $audio_bird_word_id);

            // Prompt text is imported into translation meta for text->text prompts.
            $this->assertSame('Question Cat', (string) get_post_meta($text_cat_word_id, 'word_translation', true));

            $text_rows = ll_get_words_by_category(
                $text_category_name,
                'text',
                [$wordset_id],
                [
                    'prompt_type' => 'text_translation',
                    'option_type' => 'text_title',
                ]
            );
            $this->assertCount(3, $text_rows);
            $text_row_by_id = [];
            foreach ($text_rows as $row) {
                $text_row_by_id[(int) ($row['id'] ?? 0)] = $row;
            }
            $this->assertSame('Question Cat', (string) ($text_row_by_id[$text_cat_word_id]['prompt_label'] ?? ''));
            $this->assertSame('Cat', (string) ($text_row_by_id[$text_cat_word_id]['label'] ?? ''));
            $this->assertFalse((bool) ($text_row_by_id[$text_cat_word_id]['has_audio'] ?? true));
            $this->assertFalse((bool) ($text_row_by_id[$text_cat_word_id]['has_image'] ?? true));

            $audio_rows = ll_get_words_by_category(
                $audio_category_name,
                'text_title',
                [$wordset_id],
                [
                    'prompt_type' => 'audio',
                    'option_type' => 'text_title',
                ]
            );
            $this->assertCount(3, $audio_rows);
            foreach ($audio_rows as $row) {
                $this->assertTrue((bool) ($row['has_audio'] ?? false));
            }

            $cat_audio_paths = $this->getWordAudioPathsForWord($audio_cat_word_id);
            $dog_audio_paths = $this->getWordAudioPathsForWord($audio_dog_word_id);
            $bird_audio_paths = $this->getWordAudioPathsForWord($audio_bird_word_id);
            $this->assertNotEmpty($cat_audio_paths);
            $this->assertNotEmpty($dog_audio_paths);
            $this->assertNotEmpty($bird_audio_paths);

            $text_cat_wrong_ids = $this->getSpecificWrongIdsForWord($text_cat_word_id);
            $this->assertSame([$text_bird_word_id, $text_dog_word_id], $text_cat_wrong_ids);

            $audio_cat_wrong_ids = $this->getSpecificWrongIdsForWord($audio_cat_word_id);
            $this->assertSame([$audio_bird_word_id, $audio_dog_word_id], $audio_cat_wrong_ids);
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_import_processes_external_text_to_text_csv_with_numbered_answer_columns(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Numbered Text Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $category_name = 'Numbered Text Quiz External ' . wp_generate_password(6, false, false);
        $csv = "quiz,url,page,prompt,prompt_a1,a2,a3,a4,audio1,audio2,audio3,audio4,status\n";
        $csv .= $category_name . ",https://example.test/cat,0,Question Cat,Cat,Dog,Bird,Lynx,,,,,retried_from_hash_route_dom\n";
        $csv .= $category_name . ",https://example.test/dog,0,Question Dog,Dog,Cat,,,,,,,retried_from_hash_route_dom\n";
        $csv .= $category_name . ",https://example.test/bird,0,Question Bird,Bird,Cat,Dog,,,,,,retried_from_hash_route_dom\n";

        $zip_path = $this->createExternalZip([
            'text-to-text-numbered.csv' => $csv,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $term = get_term_by('name', $category_name, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $term);
            $category_id = $this->getEffectiveCategoryIdForWordset($term, $wordset_id);

            $this->assertSame('text_translation', (string) get_term_meta($category_id, 'll_quiz_prompt_type', true));
            $this->assertSame('text_title', (string) get_term_meta($category_id, 'll_quiz_option_type', true));

            $cat_word_id = $this->findWordIdByTitleAndCategory('Cat', $category_id);
            $dog_word_id = $this->findWordIdByTitleAndCategory('Dog', $category_id);
            $bird_word_id = $this->findWordIdByTitleAndCategory('Bird', $category_id);

            $this->assertGreaterThan(0, $cat_word_id);
            $this->assertGreaterThan(0, $dog_word_id);
            $this->assertGreaterThan(0, $bird_word_id);

            $this->assertSame('Question Cat', (string) get_post_meta($cat_word_id, 'word_translation', true));
            $this->assertSame('Question Dog', (string) get_post_meta($dog_word_id, 'word_translation', true));
            $this->assertSame('Question Bird', (string) get_post_meta($bird_word_id, 'word_translation', true));
            $this->assertSame([], $this->getWordAudioPathsForWord($cat_word_id));

            $rows = ll_get_words_by_category(
                $category_name,
                'text_title',
                [$wordset_id],
                [
                    'prompt_type' => 'text_translation',
                    'option_type' => 'text_title',
                ]
            );

            $this->assertCount(3, $rows);
            $rows_by_id = [];
            foreach ($rows as $row) {
                $rows_by_id[(int) ($row['id'] ?? 0)] = $row;
            }

            $this->assertSame('Question Cat', (string) ($rows_by_id[$cat_word_id]['prompt_label'] ?? ''));
            $this->assertSame('Cat', (string) ($rows_by_id[$cat_word_id]['label'] ?? ''));
            $this->assertFalse((bool) ($rows_by_id[$cat_word_id]['has_audio'] ?? true));
            $this->assertFalse((bool) ($rows_by_id[$cat_word_id]['has_image'] ?? true));

            $cat_wrong_titles = $this->getWordTitlesForIds($this->getSpecificWrongIdsForWord($cat_word_id));
            sort($cat_wrong_titles, SORT_STRING);
            $this->assertSame(['Bird', 'Dog'], $cat_wrong_titles);
            $this->assertContains('Lynx', $this->getSpecificWrongTextsForWord($cat_word_id));
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_import_processes_external_text_to_image_csv_with_correct_image_alias_and_wrong_image_columns(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Correct Image Alias Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $category_name = 'Correct Image Alias Quiz ' . wp_generate_password(6, false, false);
        $csv = "quiz,source_type,source_url,correct_answer,correct_image_file,wrong_image_1,wrong_image_2,wrong_image_3\n";
        $csv .= $category_name . ",match_image_text,#/lesson/130/cat,Cat,cat.jpg,dog.jpg,bird.jpg,\n";
        $csv .= $category_name . ",match_image_text,#/lesson/130/dog,Dog,dog.jpg,cat.jpg,bird.jpg,\n";
        $csv .= $category_name . ",match_image_text,#/lesson/130/bird,Bird,bird.jpg,cat.jpg,dog.jpg,\n";

        $png = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($png);

        $zip_path = $this->createExternalZip([
            'read_select_image_from_drag_remaining.csv' => $csv,
            'images/cat.webp' => $png,
            'images/dog.webp' => $png,
            'images/bird.webp' => $png,
        ]);

        try {
            $preview = ll_tools_read_import_preview_from_zip($zip_path);
            $this->assertFalse(is_wp_error($preview), is_wp_error($preview) ? $preview->get_error_message() : '');
            $this->assertIsArray($preview);

            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $term = get_term_by('name', $category_name, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $term);
            $category_id = $this->getEffectiveCategoryIdForWordset($term, $wordset_id);

            $this->assertSame('text_title', (string) get_term_meta($category_id, 'll_quiz_prompt_type', true));
            $this->assertSame('image', (string) get_term_meta($category_id, 'll_quiz_option_type', true));

            $cat_word_id = $this->findWordIdByTitleAndCategory('Cat', $category_id);
            $dog_word_id = $this->findWordIdByTitleAndCategory('Dog', $category_id);
            $bird_word_id = $this->findWordIdByTitleAndCategory('Bird', $category_id);

            $this->assertGreaterThan(0, $cat_word_id);
            $this->assertGreaterThan(0, $dog_word_id);
            $this->assertGreaterThan(0, $bird_word_id);

            $this->assertGreaterThan(0, (int) get_post_thumbnail_id($cat_word_id));
            $this->assertGreaterThan(0, (int) get_post_thumbnail_id($dog_word_id));
            $this->assertGreaterThan(0, (int) get_post_thumbnail_id($bird_word_id));

            $this->assertSame([], $this->getSpecificWrongIdsForWord($cat_word_id));
            $this->assertSame([], $this->getSpecificWrongTextsForWord($cat_word_id));

            $rules = ll_tools_get_word_option_rules($wordset_id, $category_id);
            $this->assertIsArray($rules);
            $groups = isset($rules['groups']) && is_array($rules['groups']) ? $rules['groups'] : [];
            $this->assertNotEmpty($groups);

            $csv_group_ids = [];
            foreach ($groups as $group) {
                $label = isset($group['label']) ? (string) $group['label'] : '';
                $ids = isset($group['word_ids']) && is_array($group['word_ids'])
                    ? array_values(array_map('intval', $group['word_ids']))
                    : [];
                if (strpos($label, 'CSV image import ') === 0) {
                    $csv_group_ids = array_merge($csv_group_ids, $ids);
                }
            }
            $csv_group_ids = array_values(array_unique(array_map('intval', $csv_group_ids)));
            sort($csv_group_ids, SORT_NUMERIC);
            $this->assertContains($cat_word_id, $csv_group_ids);
            $this->assertContains($dog_word_id, $csv_group_ids);
            $this->assertContains($bird_word_id, $csv_group_ids);

            $rows = ll_get_words_by_category(
                $category_name,
                'image',
                [$wordset_id],
                [
                    'prompt_type' => 'text_title',
                    'option_type' => 'image',
                ]
            );
            $this->assertCount(3, $rows);

            $rows_by_id = [];
            foreach ($rows as $row) {
                $rows_by_id[(int) ($row['id'] ?? 0)] = $row;
            }

            $this->assertNotEmpty((array) ($rows_by_id[$cat_word_id]['option_groups'] ?? []));
            $this->assertNotEmpty((array) ($rows_by_id[$dog_word_id]['option_groups'] ?? []));
            $this->assertNotEmpty((array) ($rows_by_id[$bird_word_id]['option_groups'] ?? []));
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_import_processes_external_audio_text_to_text_csv_with_extra_columns(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Audio Text Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $category_name = 'Audio Text Quiz External ' . wp_generate_password(6, false, false);
        $csv = "quiz,source_type,source_url,prompt_text,audio_file,correct_answer,wrong_answer_1,wrong_answer_2,wrong_answer_3,status\n";
        $csv .= $category_name . ",multiple_choice_text,#/lesson/132/multiple_choice/cat,Question Cat,cat_prompt.wav,Cat,Dog,Bird,,ok\n";
        $csv .= $category_name . ",multiple_choice_text,#/lesson/132/multiple_choice/dog,Question Dog,dog_prompt.wav,Dog,Cat,,,\n";
        $csv .= $category_name . ",multiple_choice_text,#/lesson/132/multiple_choice/bird,Question Bird,bird_prompt.wav,Bird,Cat,Dog,,ok\n";

        $zip_path = $this->createExternalZip([
            'audio-text-to-text.csv' => $csv,
            // Test extension drift: CSV references .wav while files are .mp3.
            'audio/cat_prompt.mp3' => self::TINY_MP3_BYTES,
            'audio/dog_prompt.mp3' => self::TINY_MP3_BYTES,
            'audio/bird_prompt.mp3' => self::TINY_MP3_BYTES,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $term = get_term_by('name', $category_name, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $term);
            $category_id = $this->getEffectiveCategoryIdForWordset($term, $wordset_id);

            $this->assertSame('audio_text_translation', (string) get_term_meta($category_id, 'll_quiz_prompt_type', true));
            $this->assertSame('text_title', (string) get_term_meta($category_id, 'll_quiz_option_type', true));

            $cat_word_id = $this->findWordIdByTitleAndCategory('Cat', $category_id);
            $dog_word_id = $this->findWordIdByTitleAndCategory('Dog', $category_id);
            $bird_word_id = $this->findWordIdByTitleAndCategory('Bird', $category_id);

            $this->assertGreaterThan(0, $cat_word_id);
            $this->assertGreaterThan(0, $dog_word_id);
            $this->assertGreaterThan(0, $bird_word_id);

            $this->assertSame('Question Cat', (string) get_post_meta($cat_word_id, 'word_translation', true));
            $this->assertSame('Question Dog', (string) get_post_meta($dog_word_id, 'word_translation', true));
            $this->assertSame('Question Bird', (string) get_post_meta($bird_word_id, 'word_translation', true));

            $cat_audio_paths = $this->getWordAudioPathsForWord($cat_word_id);
            $dog_audio_paths = $this->getWordAudioPathsForWord($dog_word_id);
            $bird_audio_paths = $this->getWordAudioPathsForWord($bird_word_id);
            $this->assertNotEmpty($cat_audio_paths);
            $this->assertNotEmpty($dog_audio_paths);
            $this->assertNotEmpty($bird_audio_paths);

            $rows = ll_get_words_by_category(
                $category_name,
                'text_title',
                [$wordset_id],
                [
                    'prompt_type' => 'audio_text_translation',
                    'option_type' => 'text_title',
                ]
            );

            $this->assertCount(3, $rows);
            $row_by_id = [];
            foreach ($rows as $row) {
                $row_by_id[(int) ($row['id'] ?? 0)] = $row;
            }

            $this->assertSame('Question Cat', (string) ($row_by_id[$cat_word_id]['prompt_label'] ?? ''));
            $this->assertSame('Cat', (string) ($row_by_id[$cat_word_id]['label'] ?? ''));
            $this->assertTrue((bool) ($row_by_id[$cat_word_id]['has_audio'] ?? false));
            $this->assertSame('Question Dog', (string) ($row_by_id[$dog_word_id]['prompt_label'] ?? ''));
            $this->assertTrue((bool) ($row_by_id[$dog_word_id]['has_audio'] ?? false));
            $this->assertSame('Question Bird', (string) ($row_by_id[$bird_word_id]['prompt_label'] ?? ''));
            $this->assertTrue((bool) ($row_by_id[$bird_word_id]['has_audio'] ?? false));

            $cat_wrong_titles = $this->getWordTitlesForIds($this->getSpecificWrongIdsForWord($cat_word_id));
            sort($cat_wrong_titles, SORT_STRING);
            $this->assertSame(['Bird', 'Dog'], $cat_wrong_titles);
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_import_processes_external_image_to_text_audio_csv_with_answer_audio_columns(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Image Audio Text Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $category_name = 'Image Audio Text Quiz ' . wp_generate_password(6, false, false);
        $csv = "quiz,activity_id,page_index,source_url,image_file,correct_answer,correct_audio_file,wrong_answer_1,wrong_audio_1,wrong_answer_2,wrong_audio_2,wrong_answer_3,wrong_audio_3\n";
        $csv .= $category_name . ",32,0,#/lesson/132/cat,cat.jpg,Cat,cat_prompt.wav,Dog,dog_prompt.wav,Bird,bird_prompt.wav,,\n";
        $csv .= $category_name . ",32,1,#/lesson/132/dog,dog.jpg,Dog,dog_prompt.wav,Cat,cat_prompt.wav,Bird,bird_prompt.wav,,\n";

        $png = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($png);

        $zip_path = $this->createExternalZip([
            'image-to-text-audio.csv' => $csv,
            'images/cat.webp' => $png,
            'images/dog.webp' => $png,
            // Test extension drift: CSV references .jpg/.wav while files are .webp/.mp3.
            'audio/cat_prompt.mp3' => self::TINY_MP3_BYTES,
            'audio/dog_prompt.mp3' => self::TINY_MP3_BYTES,
            'audio/bird_prompt.mp3' => self::TINY_MP3_BYTES,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $term = get_term_by('name', $category_name, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $term);
            $category_id = $this->getEffectiveCategoryIdForWordset($term, $wordset_id);

            $this->assertSame('image', (string) get_term_meta($category_id, 'll_quiz_prompt_type', true));
            $this->assertSame('text_audio', (string) get_term_meta($category_id, 'll_quiz_option_type', true));

            $cat_word_id = $this->findWordIdByTitleAndCategory('Cat', $category_id);
            $dog_word_id = $this->findWordIdByTitleAndCategory('Dog', $category_id);
            $bird_word_id = $this->findWordIdByTitleAndCategory('Bird', $category_id);

            $this->assertGreaterThan(0, $cat_word_id);
            $this->assertGreaterThan(0, $dog_word_id);
            $this->assertGreaterThan(0, $bird_word_id);

            $this->assertGreaterThan(0, (int) get_post_thumbnail_id($cat_word_id));
            $this->assertGreaterThan(0, (int) get_post_thumbnail_id($dog_word_id));
            $this->assertSame(0, (int) get_post_thumbnail_id($bird_word_id));

            $this->assertNotEmpty($this->getWordAudioPathsForWord($cat_word_id));
            $this->assertNotEmpty($this->getWordAudioPathsForWord($dog_word_id));
            $this->assertNotEmpty($this->getWordAudioPathsForWord($bird_word_id));

            $cat_wrong_titles = $this->getWordTitlesForIds($this->getSpecificWrongIdsForWord($cat_word_id));
            sort($cat_wrong_titles, SORT_STRING);
            $this->assertSame(['Bird', 'Dog'], $cat_wrong_titles);

            $rows = ll_get_words_by_category(
                $category_name,
                'text_audio',
                [$wordset_id],
                [
                    'prompt_type' => 'image',
                    'option_type' => 'text_audio',
                ]
            );
            $this->assertCount(3, $rows);

            $rows_by_id = [];
            foreach ($rows as $row) {
                $rows_by_id[(int) ($row['id'] ?? 0)] = $row;
            }

            $this->assertTrue((bool) ($rows_by_id[$cat_word_id]['has_image'] ?? false));
            $this->assertTrue((bool) ($rows_by_id[$cat_word_id]['has_audio'] ?? false));
            $this->assertFalse((bool) ($rows_by_id[$cat_word_id]['is_specific_wrong_answer_only'] ?? true));

            $this->assertFalse((bool) ($rows_by_id[$bird_word_id]['has_image'] ?? true));
            $this->assertTrue((bool) ($rows_by_id[$bird_word_id]['has_audio'] ?? false));
            $this->assertTrue((bool) ($rows_by_id[$bird_word_id]['is_specific_wrong_answer_only'] ?? false));

            $count = ll_get_words_by_category_count(
                $category_name,
                'text_audio',
                [$wordset_id],
                [
                    'prompt_type' => 'image',
                    'option_type' => 'text_audio',
                ]
            );
            $this->assertSame(2, $count);
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_import_image_to_text_audio_does_not_multiply_shared_answer_audio_or_wrong_ids(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Binary Audio Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $category_name = 'Binary Image Audio Quiz ' . wp_generate_password(6, false, false);
        $csv = "quiz,activity_id,page_index,source_url,image_file,correct_answer,correct_audio_file,wrong_answer_1,wrong_audio_1\n";
        $csv .= $category_name . ",286,0,#/lesson/1/true-1,true.jpg,True,true_1.wav,False,false_1.wav\n";
        $csv .= $category_name . ",286,1,#/lesson/1/false-1,false.jpg,False,false_1.wav,True,true_1.wav\n";
        $csv .= $category_name . ",286,2,#/lesson/1/true-2,true2.jpg,True,true_2.wav,False,false_2.wav\n";
        $csv .= $category_name . ",286,3,#/lesson/1/false-2,false2.jpg,False,false_2.wav,True,true_2.wav\n";

        $png = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($png);

        $zip_path = $this->createExternalZip([
            'image-to-text-audio-duplicates.csv' => $csv,
            'images/true.webp' => $png,
            'images/false.webp' => $png,
            'images/true2.webp' => $png,
            'images/false2.webp' => $png,
            'audio/true_1.mp3' => self::TINY_MP3_BYTES,
            'audio/false_1.mp3' => self::TINY_MP3_BYTES,
            'audio/true_2.mp3' => self::TINY_MP3_BYTES,
            'audio/false_2.mp3' => self::TINY_MP3_BYTES,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $term = get_term_by('name', $category_name, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $term);
            $category_id = $this->getEffectiveCategoryIdForWordset($term, $wordset_id);

            $true_ids = $this->findWordIdsByTitleAndCategory('True', $category_id);
            $false_ids = $this->findWordIdsByTitleAndCategory('False', $category_id);
            $this->assertCount(2, $true_ids);
            $this->assertCount(2, $false_ids);

            $this->assertCount(1, $this->getWordAudioPathsForWord($true_ids[0]));
            $this->assertCount(1, $this->getWordAudioPathsForWord($true_ids[1]));
            $this->assertCount(1, $this->getWordAudioPathsForWord($false_ids[0]));
            $this->assertCount(1, $this->getWordAudioPathsForWord($false_ids[1]));

            $this->assertSame([$false_ids[0]], $this->getSpecificWrongIdsForWord($true_ids[0]));
            $this->assertSame([$true_ids[0]], $this->getSpecificWrongIdsForWord($false_ids[0]));

            $all_rows = ll_get_words_by_category(
                $category_name,
                'text_audio',
                [$wordset_id],
                [
                    'prompt_type' => 'image',
                    'option_type' => 'text_audio',
                ]
            );
            $this->assertCount(4, $all_rows);
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_import_audio_to_text_stores_unresolved_wrong_answers_as_text_meta(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Audio Reserved Wrongset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $audio_category_name = 'Audio Reserved Wrongs ' . wp_generate_password(6, false, false);
        $audio_to_text_csv = "quiz,audio_file,correct_answer,wrong_answer_1,wrong_answer_2,wrong_answer_3\n";
        $audio_to_text_csv .= $audio_category_name . ",cat_prompt.wav,Cat,Lynx,Dog,\n";
        $audio_to_text_csv .= $audio_category_name . ",dog_prompt.wav,Dog,Cat,,\n";

        $zip_path = $this->createExternalZip([
            'audio-to-text.csv' => $audio_to_text_csv,
            // Test extension drift: CSV references .wav while files are .mp3.
            'audio/cat_prompt.mp3' => self::TINY_MP3_BYTES,
            'audio/dog_prompt.mp3' => self::TINY_MP3_BYTES,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $audio_term = get_term_by('name', $audio_category_name, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $audio_term);
            $audio_category_id = $this->getEffectiveCategoryIdForWordset($audio_term, $wordset_id);

            $this->assertSame('audio', (string) get_term_meta($audio_category_id, 'll_quiz_prompt_type', true));
            $this->assertSame('text_title', (string) get_term_meta($audio_category_id, 'll_quiz_option_type', true));

            $cat_word_id = $this->findWordIdByTitleAndCategory('Cat', $audio_category_id);
            $dog_word_id = $this->findWordIdByTitleAndCategory('Dog', $audio_category_id);
            $lynx_word_id = $this->findWordIdByTitleAndCategory('Lynx', $audio_category_id);

            $this->assertGreaterThan(0, $cat_word_id);
            $this->assertGreaterThan(0, $dog_word_id);
            $this->assertSame(0, $lynx_word_id);

            $cat_audio_paths = $this->getWordAudioPathsForWord($cat_word_id);
            $dog_audio_paths = $this->getWordAudioPathsForWord($dog_word_id);
            $this->assertNotEmpty($cat_audio_paths);
            $this->assertNotEmpty($dog_audio_paths);

            $cat_wrong_ids = $this->getSpecificWrongIdsForWord($cat_word_id);
            $this->assertContains($dog_word_id, $cat_wrong_ids);
            $this->assertNotContains($lynx_word_id, $cat_wrong_ids);
            $this->assertSame(['Lynx', 'Dog'], $this->getSpecificWrongTextsForWord($cat_word_id));

            $audio_rows = ll_get_words_by_category(
                $audio_category_name,
                'text_title',
                [$wordset_id],
                [
                    'prompt_type' => 'audio',
                    'option_type' => 'text_title',
                ]
            );
            $this->assertCount(2, $audio_rows);

            $audio_row_by_id = [];
            foreach ($audio_rows as $row) {
                $audio_row_by_id[(int) ($row['id'] ?? 0)] = $row;
            }

            $lesson_word_ids = ll_tools_get_lesson_word_ids_for_transcription($wordset_id, $audio_category_id);
            $this->assertContains($cat_word_id, $lesson_word_ids);
            $this->assertContains($dog_word_id, $lesson_word_ids);
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_import_audio_to_text_does_not_resolve_wrong_answers_to_other_categories(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Audio Cross-Category Wrongset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $category_a = 'Audio Cat A ' . wp_generate_password(6, false, false);
        $category_b = 'Audio Cat B ' . wp_generate_password(6, false, false);

        $audio_to_text_csv = "quiz,audio_file,correct_answer,wrong_answer_1,wrong_answer_2,wrong_answer_3\n";
        $audio_to_text_csv .= $category_a . ",a1_prompt.wav,Alpha,Shared Wrong,Beta,\n";
        $audio_to_text_csv .= $category_a . ",a2_prompt.wav,Beta,Alpha,,\n";
        $audio_to_text_csv .= $category_b . ",b1_prompt.wav,Shared Wrong,Other,,\n";
        $audio_to_text_csv .= $category_b . ",b2_prompt.wav,Other,Shared Wrong,,\n";

        $zip_path = $this->createExternalZip([
            'audio-to-text.csv' => $audio_to_text_csv,
            // Test extension drift: CSV references .wav while files are .mp3.
            'audio/a1_prompt.mp3' => self::TINY_MP3_BYTES,
            'audio/a2_prompt.mp3' => self::TINY_MP3_BYTES,
            'audio/b1_prompt.mp3' => self::TINY_MP3_BYTES,
            'audio/b2_prompt.mp3' => self::TINY_MP3_BYTES,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $term_a = get_term_by('name', $category_a, 'word-category');
            $term_b = get_term_by('name', $category_b, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $term_a);
            $this->assertInstanceOf(WP_Term::class, $term_b);
            $category_a_id = $this->getEffectiveCategoryIdForWordset($term_a, $wordset_id);
            $category_b_id = $this->getEffectiveCategoryIdForWordset($term_b, $wordset_id);

            $alpha_id = $this->findWordIdByTitleAndCategory('Alpha', $category_a_id);
            $beta_id = $this->findWordIdByTitleAndCategory('Beta', $category_a_id);
            $shared_in_a_id = $this->findWordIdByTitleAndCategory('Shared Wrong', $category_a_id);
            $shared_in_b_id = $this->findWordIdByTitleAndCategory('Shared Wrong', $category_b_id);

            $this->assertGreaterThan(0, $alpha_id);
            $this->assertGreaterThan(0, $beta_id);
            $this->assertSame(0, $shared_in_a_id);
            $this->assertGreaterThan(0, $shared_in_b_id);

            $alpha_wrong_ids = $this->getSpecificWrongIdsForWord($alpha_id);
            $this->assertContains($beta_id, $alpha_wrong_ids);
            $this->assertNotContains($shared_in_b_id, $alpha_wrong_ids);
            $this->assertSame(['Shared Wrong', 'Beta'], $this->getSpecificWrongTextsForWord($alpha_id));

            $lesson_a_word_ids = ll_tools_get_lesson_word_ids_for_transcription($wordset_id, $category_a_id);
            $this->assertContains($alpha_id, $lesson_a_word_ids);
            $this->assertContains($beta_id, $lesson_a_word_ids);
            $this->assertNotContains($shared_in_b_id, $lesson_a_word_ids);
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_import_decodes_windows_1255_csv_values_and_generates_quiz_page(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }
        if (!function_exists('mb_convert_encoding') && !function_exists('iconv')) {
            $this->markTestSkipped('mb_convert_encoding or iconv is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Hebrew Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $category_name = 'Hebrew External ' . wp_generate_password(6, false, false);
        $utf8_csv = "quiz,prompt_text,correct_answer,wrong_answer_1,wrong_answer_2,wrong_answer_3\n";
        $utf8_csv .= $category_name . ",שלום,שלום,תודה,בית,כלב\n";
        $utf8_csv .= $category_name . ",תודה,תודה,שלום,בית,כלב\n";
        $utf8_csv .= $category_name . ",בית,בית,שלום,תודה,כלב\n";
        $utf8_csv .= $category_name . ",כלב,כלב,שלום,תודה,בית\n";
        $utf8_csv .= $category_name . ",חתול,חתול,שלום,תודה,בית\n";

        $encoded_csv = '';
        if (function_exists('iconv')) {
            $iconv = @iconv('UTF-8', 'Windows-1255//IGNORE', $utf8_csv);
            $encoded_csv = is_string($iconv) ? $iconv : '';
        }
        if ($encoded_csv === '' && function_exists('mb_convert_encoding')) {
            $mb_target_encoding = 'ISO-8859-8';
            if (function_exists('mb_list_encodings')) {
                $available = array_map('strtoupper', (array) mb_list_encodings());
                if (in_array('CP1255', $available, true)) {
                    $mb_target_encoding = 'CP1255';
                } elseif (in_array('ISO-8859-8', $available, true)) {
                    $mb_target_encoding = 'ISO-8859-8';
                } else {
                    $mb_target_encoding = '';
                }
            }
            if ($mb_target_encoding !== '') {
                $encoded_csv = (string) mb_convert_encoding($utf8_csv, $mb_target_encoding, 'UTF-8');
            }
        }
        if ($encoded_csv === '') {
            $this->markTestSkipped('Could not encode test CSV to Windows-1255.');
        }

        $this->assertSame($utf8_csv, ll_tools_import_convert_external_csv_bytes_to_utf8($encoded_csv));

        $zip_path = $this->createExternalZip([
            'hebrew-text.csv' => $encoded_csv,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $term = get_term_by('name', $category_name, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $term);
            $category_id = $this->getEffectiveCategoryIdForWordset($term, $wordset_id);

            $shalom_id = $this->findWordIdByTitleAndCategory('שלום', $category_id);
            $todah_id = $this->findWordIdByTitleAndCategory('תודה', $category_id);
            $bayit_id = $this->findWordIdByTitleAndCategory('בית', $category_id);
            $kelev_id = $this->findWordIdByTitleAndCategory('כלב', $category_id);
            $chatul_id = $this->findWordIdByTitleAndCategory('חתול', $category_id);

            $this->assertGreaterThan(0, $shalom_id);
            $this->assertGreaterThan(0, $todah_id);
            $this->assertGreaterThan(0, $bayit_id);
            $this->assertGreaterThan(0, $kelev_id);
            $this->assertGreaterThan(0, $chatul_id);
            $this->assertSame('שלום', (string) get_post_meta($shalom_id, 'word_translation', true));

            $quiz_page_id = $this->findQuizPageIdByCategoryId($category_id);
            $this->assertGreaterThan(0, $quiz_page_id);
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_csv_decoding_distinguishes_wide_headers_hebrew_and_western_text(): void
    {
        if (!function_exists('mb_convert_encoding') && !function_exists('iconv')) {
            $this->markTestSkipped('CSV transcoding requires mbstring or iconv.');
        }
        $header = "quiz,prompt_text\n";
        foreach (['UTF-16LE', 'UTF-16BE', 'UTF-32LE', 'UTF-32BE'] as $encoding) {
            $csv = $header . "fruit,apple\n";
            $wide = function_exists('mb_convert_encoding') ? mb_convert_encoding($csv, $encoding, 'UTF-8') : iconv('UTF-8', $encoding, $csv);
            $this->assertSame($csv, ll_tools_import_convert_external_csv_bytes_to_utf8($wide), $encoding);
        }
        $this->assertSame($header . "café,piñata €\n", ll_tools_import_convert_external_csv_bytes_to_utf8($header . "caf\xE9,pi\xF1ata \x80\n"));
        $long_header = $header . str_repeat("category,ascii\n", 5000);
        $this->assertSame($long_header . "word,שלום\n", ll_tools_import_convert_external_csv_bytes_to_utf8($long_header . "word,\xF9\xEC\xE5\xED\n"));
    }

    public function test_preview_accepts_utf16le_hebrew_text_to_text_csv(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }
        if (!function_exists('mb_convert_encoding') && !function_exists('iconv')) {
            $this->markTestSkipped('mb_convert_encoding or iconv is required for this test.');
        }

        $csv_utf8 = "quiz,prompt_text,correct_answer,wrong_answer_1,wrong_answer_2,wrong_answer_3\n";
        $csv_utf8 .= "Quiz 21.3,___־זֶּה?,מַה,מֶה,,\n";
        $csv_utf8 .= "Quiz 21.3,___־הוּא?,מָה,מֶה,,\n";
        $csv_utf8 .= "Quiz 21.3,___ עָשָׂה?,מֶה,מַה,,\n";
        $csv_utf8 .= "Quiz 21.3,מֶה עָשָֹה הָאִישׁ?,הָלַךְ אֶל־הֶהָרִים,הָלַכְתְּ אֶל־הֶהָרִים,הָלַכְתָּ אֶל־הֶהָרִים,\n";
        $csv_utf8 .= "Quiz 21.3,מֶה עָשְֹתָה הָאִשָּׁה?,הָלְכָה אֶל־הַיָּם,הָלַךְ אֶל־הַיָּם,הָלַכְתִּי אֶל־הַיָּם,\n";
        $csv_utf8 .= "Quiz 21.3,___ עָשִֹיתִי,אֲנִי,אַתָּה,הִיא,\n";
        $csv_utf8 .= "Quiz 21.3,___ עָשִֹיתָ,אַתָּה,הוּא,אֲנִי,\n";
        $csv_utf8 .= "Quiz 21.3,___ עָשִׂית,אַתְּ,הִיא,אָנֹכִי,\n";
        $csv_utf8 .= "Quiz 21.3,___ עָשָׂה,הוּא,הִיא,אַתְּ,\n";
        $csv_utf8 .= "Quiz 21.3,___ עָשְׂתָה,הִיא,אַתְּ,אָנֹכִי,\n";

        $csv_utf16le = '';
        if (function_exists('mb_convert_encoding')) {
            $csv_utf16le = (string) mb_convert_encoding($csv_utf8, 'UTF-16LE', 'UTF-8');
        } elseif (function_exists('iconv')) {
            $iconv = @iconv('UTF-8', 'UTF-16LE//IGNORE', $csv_utf8);
            $csv_utf16le = is_string($iconv) ? $iconv : '';
        }
        if ($csv_utf16le === '') {
            $this->markTestSkipped('Could not encode test CSV to UTF-16LE.');
        }
        $csv_bytes = "\xFF\xFE" . $csv_utf16le;

        $zip_path = $this->createExternalZip([
            'quiz-21-3.csv' => $csv_bytes,
        ]);

        try {
            $preview = ll_tools_read_import_preview_from_zip($zip_path);
            $this->assertFalse(is_wp_error($preview), is_wp_error($preview) ? $preview->get_error_message() : '');
            $this->assertIsArray($preview);

            $payload = isset($preview['payload']) && is_array($preview['payload']) ? $preview['payload'] : [];
            $this->assertCount(1, (array) ($payload['categories'] ?? []));
            $this->assertCount(10, (array) ($payload['words'] ?? []));

            $category = (array) (($payload['categories'] ?? [])[0] ?? []);
            $category_meta = isset($category['meta']) && is_array($category['meta']) ? $category['meta'] : [];
            $this->assertSame('text_translation', (string) (($category_meta['ll_quiz_prompt_type'][0] ?? '')));
            $this->assertSame('text_title', (string) (($category_meta['ll_quiz_option_type'][0] ?? '')));

            $target_word = null;
            foreach ((array) ($payload['words'] ?? []) as $word) {
                if ((string) ($word['title'] ?? '') === 'מַה') {
                    $target_word = $word;
                    break;
                }
            }

            $this->assertIsArray($target_word);
            $target_word_meta = isset($target_word['meta']) && is_array($target_word['meta']) ? $target_word['meta'] : [];
            $this->assertSame('___־זֶּה?', (string) (($target_word_meta['word_translation'][0] ?? '')));
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_import_text_to_text_stores_unresolved_wrong_answers_as_text_meta(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV Hebrew Reserved Wrongset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $category_name = 'Quiz 21.3';
        $csv = "quiz,prompt_text,correct_answer,wrong_answer_1,wrong_answer_2,wrong_answer_3\n";
        $csv .= "Quiz 21.3,___־זֶּה?,מַה,מֶה,,\n";
        $csv .= "Quiz 21.3,___־הוּא?,מָה,מֶה,,\n";
        $csv .= "Quiz 21.3,___ עָשָׂה?,מֶה,מַה,,\n";
        $csv .= "Quiz 21.3,מֶה עָשָֹה הָאִישׁ?,הָלַךְ אֶל־הֶהָרִים,הָלַכְתְּ אֶל־הֶהָרִים,הָלַכְתָּ אֶל־הֶהָרִים,\n";
        $csv .= "Quiz 21.3,מֶה עָשְֹתָה הָאִשָּׁה?,הָלְכָה אֶל־הַיָּם,הָלַךְ אֶל־הַיָּם,הָלַכְתִּי אֶל־הַיָּם,\n";
        $csv .= "Quiz 21.3,___ עָשִֹיתִי,אֲנִי,אַתָּה,הִיא,\n";
        $csv .= "Quiz 21.3,___ עָשִֹיתָ,אַתָּה,הוּא,אֲנִי,\n";
        $csv .= "Quiz 21.3,___ עָשִׂית,אַתְּ,הִיא,אָנֹכִי,\n";
        $csv .= "Quiz 21.3,___ עָשָׂה,הוּא,הִיא,אַתְּ,\n";
        $csv .= "Quiz 21.3,___ עָשְׂתָה,הִיא,אַתְּ,אָנֹכִי,\n";

        $zip_path = $this->createExternalZip([
            'quiz-21-3.csv' => $csv,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $term = get_term_by('name', $category_name, 'word-category');
            $this->assertInstanceOf(WP_Term::class, $term);
            $category_id = $this->getEffectiveCategoryIdForWordset($term, $wordset_id);

            $hiy_id = $this->findWordIdByTitleAndCategory('הִיא', $category_id);
            $at_id = $this->findWordIdByTitleAndCategory('אַתְּ', $category_id);
            $halach_id = $this->findWordIdByTitleAndCategory('הָלַךְ אֶל־הֶהָרִים', $category_id);
            $halcha_id = $this->findWordIdByTitleAndCategory('הָלְכָה אֶל־הַיָּם', $category_id);

            $this->assertGreaterThan(0, $hiy_id);
            $this->assertGreaterThan(0, $at_id);
            $this->assertGreaterThan(0, $halach_id);
            $this->assertGreaterThan(0, $halcha_id);

            $hiy_wrong_ids = $this->getSpecificWrongIdsForWord($hiy_id);
            $hiy_wrong_titles = $this->getWordTitlesForIds($hiy_wrong_ids);
            $this->assertContains('אַתְּ', $hiy_wrong_titles);
            $this->assertNotContains('אָנֹכִי', $hiy_wrong_titles);
            $this->assertContains('אָנֹכִי', $this->getSpecificWrongTextsForWord($hiy_id));

            $at_wrong_ids = $this->getSpecificWrongIdsForWord($at_id);
            $at_wrong_titles = $this->getWordTitlesForIds($at_wrong_ids);
            $this->assertContains('הִיא', $at_wrong_titles);
            $this->assertNotContains('אָנֹכִי', $at_wrong_titles);
            $this->assertContains('אָנֹכִי', $this->getSpecificWrongTextsForWord($at_id));

            $halach_wrong_titles = $this->getWordTitlesForIds($this->getSpecificWrongIdsForWord($halach_id));
            $this->assertSame([], $halach_wrong_titles);
            $halach_wrong_texts = $this->getSpecificWrongTextsForWord($halach_id);
            $this->assertContains('הָלַכְתְּ אֶל־הֶהָרִים', $halach_wrong_texts);
            $this->assertContains('הָלַכְתָּ אֶל־הֶהָרִים', $halach_wrong_texts);

            $halcha_wrong_titles = $this->getWordTitlesForIds($this->getSpecificWrongIdsForWord($halcha_id));
            $this->assertSame([], $halcha_wrong_titles);
            $halcha_wrong_texts = $this->getSpecificWrongTextsForWord($halcha_id);
            $this->assertContains('הָלַךְ אֶל־הַיָּם', $halcha_wrong_texts);
            $this->assertContains('הָלַכְתִּי אֶל־הַיָּם', $halcha_wrong_texts);
        } finally {
            @unlink($zip_path);
        }
    }

    public function test_text_to_image_import_overwrites_existing_word_title_and_clears_translation_meta(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive is required for this test.');
        }

        $admin_id = self::factory()->user->create(['role' => 'administrator']);
        wp_set_current_user($admin_id);

        $wordset_term = wp_insert_term('External CSV TextToImage Wordset ' . wp_generate_password(6, false, false), 'wordset');
        $this->assertFalse(is_wp_error($wordset_term));
        $this->assertIsArray($wordset_term);
        $wordset_id = (int) $wordset_term['term_id'];

        $category_name = 'TextToImage Existing ' . wp_generate_password(6, false, false);
        $category_slug = sanitize_title($category_name);

        $insert_term = wp_insert_term($category_name, 'word-category', ['slug' => $category_slug]);
        $this->assertFalse(is_wp_error($insert_term));
        $this->assertIsArray($insert_term);
        $category_id = (int) $insert_term['term_id'];

        $existing_word_id = self::factory()->post->create([
            'post_type' => 'words',
            'post_status' => 'publish',
            'post_title' => 'Old Title',
            'post_name' => sanitize_title($category_slug . '-apple'),
        ]);
        wp_set_post_terms($existing_word_id, [$category_id], 'word-category', false);
        wp_set_post_terms($existing_word_id, [$wordset_id], 'wordset', false);
        update_post_meta($existing_word_id, 'word_translation', 'Old Translation');
        update_post_meta($existing_word_id, 'word_english_meaning', 'Old Legacy Translation');

        $text_to_image_csv = "quiz,image,correct_answer\n";
        $text_to_image_csv .= $category_name . ",apple.jpg,Apple\n";
        $png = base64_decode(self::ONE_PIXEL_PNG_BASE64, true);
        $this->assertIsString($png);

        $zip_path = $this->createExternalZip([
            'text-to-image.csv' => $text_to_image_csv,
            'images/apple.webp' => $png,
        ]);

        try {
            $result = ll_tools_process_import_zip($zip_path, [
                'wordset_mode' => 'assign_existing',
                'target_wordset_id' => $wordset_id,
            ]);

            $this->assertIsArray($result);
            $this->assertTrue((bool) ($result['ok'] ?? false), implode(' | ', (array) ($result['errors'] ?? [])));
            $this->assertEmpty((array) ($result['errors'] ?? []));

            $updated_word = get_post($existing_word_id);
            $this->assertInstanceOf(WP_Post::class, $updated_word);
            $this->assertSame('Apple', (string) $updated_word->post_title);
            $this->assertSame('', (string) get_post_meta($existing_word_id, 'word_translation', true));
            $this->assertSame('', (string) get_post_meta($existing_word_id, 'word_english_meaning', true));
        } finally {
            @unlink($zip_path);
        }
    }
}
