<?php
declare(strict_types=1);

final class DictionaryLinkedRecordingTest extends LL_Tools_TestCase
{
    public function test_each_linked_card_lists_only_its_own_public_wordsets(): void
    {
        $entry = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry', 'post_status' => 'publish', 'post_title' => 'Cards',
        ]);
        $north = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'North Set']);
        $south = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'South Set']);
        $private = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Hidden Set']);
        update_term_meta($private, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');
        $words = [];
        foreach ([[$private, $north], [$south], [$north, $south], [$private]] as $i => $sets) {
            $word = self::factory()->post->create([
                'post_type' => 'words', 'post_status' => 'publish', 'post_title' => 'Card ' . $i,
            ]);
            wp_set_object_terms($word, $sets, 'wordset');
            update_post_meta($word, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, (string) $entry);
            $words[] = $word;
        }
        ll_tools_dictionary_refresh_entry_search_meta($entry);
        wp_set_current_user(0);
        $html = ll_tools_dictionary_render_detail_view($entry, 'https://example.org/sozluk/', ['tr']);
        $this->assertStringNotContainsString('Hidden Set', $html);
        $this->assertStringNotContainsString('data-word-id="' . $words[3] . '"', $html);
        preg_match_all('/data-word-id="(\d+)"[^>]*><div class="ll-dictionary__word-sets"[^>]*>(.*?)<\/div>/s', $html, $cards);
        $this->assertSame([
            $words[0] => 'North Set', $words[1] => 'South Set', $words[2] => 'North SetSouth Set',
        ], array_combine($cards[1], array_map('wp_strip_all_tags', $cards[2])));
    }

    public function test_dictionary_detail_keeps_audio_without_an_image_and_hides_drafts(): void
    {
        $entry = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry', 'post_status' => 'publish', 'post_title' => 'dös yo',
        ]);
        update_post_meta($entry, LL_TOOLS_DICTIONARY_ENTRY_SENSES_META_KEY, [
            ['definition' => 'on bir', 'entry_type' => 'phrase', 'entry_lang' => 'zza', 'def_lang' => 'tr'],
        ]);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        $recording_type = term_exists('isolation', 'recording_type') ?: wp_insert_term('Isolation', 'recording_type', ['slug' => 'isolation']);
        $this->assertIsArray($recording_type);
        foreach (['publish', 'draft'] as $status) {
            $word = self::factory()->post->create([
                'post_type' => 'words', 'post_status' => $status, 'post_title' => $status === 'publish' ? '11' : '12',
            ]);
            wp_set_post_terms($word, [$category], 'word-category');
            $audio = self::factory()->post->create([
                'post_type' => 'word_audio', 'post_status' => 'publish', 'post_parent' => $word,
            ]);
            wp_set_post_terms($audio, [(int) $recording_type['term_id']], 'recording_type');
            update_post_meta($audio, 'audio_file_path', 'https://example.org/' . $status . '.mp3');
            update_post_meta($audio, 'recording_text', $status === 'publish' ? 'dös yo' : 'dös dı');
            update_post_meta($word, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, (string) $entry);
            $ids[$status] = $word;
        }
        ll_tools_dictionary_refresh_entry_search_meta($entry);
        wp_set_current_user(0);
        $html = ll_tools_dictionary_render_detail_view($entry, 'https://example.org/sozluk/', ['tr']);
        $this->assertStringContainsString('data-word-id="' . $ids['publish'] . '"', $html);
        $this->assertStringContainsString('data-audio-url="https://example.org/publish.mp3"', $html);
        $this->assertStringNotContainsString('draft.mp3', $html);
        $this->assertStringNotContainsString('data-word-id="' . $ids['draft'] . '"', $html);
        $regular = do_shortcode('[word_grid word_ids="' . $ids['publish'] . '"]');
        $this->assertStringNotContainsString('publish.mp3', $regular);
    }
}
