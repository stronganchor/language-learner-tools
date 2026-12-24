<?php
declare(strict_types=1);

final class DictionaryLinkedWordPrivacyTest extends LL_Tools_TestCase
{
    public function test_public_cards_filter_before_counting_and_limiting_even_if_an_admin_warms_the_cache(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $entry = self::factory()->post->create([
            'post_type' => 'll_dictionary_entry',
            'post_status' => 'publish',
            'post_title' => 'Visibility fixture',
        ]);
        $category = self::factory()->term->create(['taxonomy' => 'word-category']);
        $private_set = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Private fixture set']);
        $visible_set = self::factory()->term->create(['taxonomy' => 'wordset', 'name' => 'Public fixture set']);
        update_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'private');
        update_term_meta($private_set, LL_TOOLS_WORDSET_VISIBILITY_META_KEY, 'private');

        foreach (['A Draft', 'B Restricted category', 'C Restricted set', 'D Protected', 'E Public'] as $index => $label) {
            $word = self::factory()->post->create([
                'post_type' => 'words',
                'post_status' => $index === 0 ? 'draft' : 'publish',
                'post_password' => $index === 3 ? 'secret' : '',
                'post_title' => $label,
            ]);
            wp_set_object_terms($word, [$index === 2 ? $private_set : $visible_set], 'wordset');
            if ($index === 1) {
                wp_set_object_terms($word, [$category], 'word-category');
            }
            update_post_meta($word, LL_TOOLS_WORD_DICTIONARY_ENTRY_META_KEY, (string) $entry);
        }
        ll_tools_refresh_dictionary_entry_wordset_scope_meta($entry);
        ll_tools_bump_dictionary_browser_cache_version();
        $admin = ll_tools_dictionary_get_entry_data($entry, 3, 1);
        $this->assertSame(1, $admin['linked_word_count']);
        wp_set_current_user(0);
        $guest = ll_tools_dictionary_get_entry_data($entry, 3, 1);
        $this->assertSame(1, $guest['linked_word_count']);
        $this->assertSame(['E Public'], array_column($guest['linked_words'], 'word_text'));
        $this->assertNotContains('Private fixture set', $guest['wordset_names']);
        $this->assertSame(['E Public'], array_column(ll_tools_dictionary_get_linked_word_previews($entry), 'word_text'));
        $args = ['per_page' => 5, 'post_status' => ['publish'], 'linked_word_limit' => 1];
        foreach ([1, 2] as $pass) {
            $result = ll_tools_dictionary_query_entries($args);
            $item = array_column($result['items'], null, 'id')[$entry];
            $this->assertSame(1, $item['linked_word_count']);
            $this->assertSame(['E Public'], array_column($item['linked_words'], 'word_text'));
        }

        update_term_meta($category, LL_TOOLS_CATEGORY_VISIBILITY_META_KEY, 'public');
        $changed = ll_tools_dictionary_get_entry_data($entry, 3, 1);
        $this->assertSame(2, $changed['linked_word_count']);
        $this->assertSame(['B Restricted category'], array_column($changed['linked_words'], 'word_text'));
        wp_set_object_terms($word, [$private_set], 'wordset');
        $this->assertSame(1, ll_tools_dictionary_get_entry_data($entry, 3, 1)['linked_word_count']);
    }
}
