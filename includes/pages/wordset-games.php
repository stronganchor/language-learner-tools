<?php
// /includes/pages/wordset-games.php
if (!defined('WPINC')) { die; }
require_once dirname(__DIR__) . '/lib/mutation-job-state.php';
require_once dirname(__DIR__) . '/lib/wordset-game-progress.php';
require_once dirname(__DIR__) . '/lib/wordset-game-lessons.php';

function ll_tools_wordset_games_loading_indicator(): string {
    return '<span class="ll-game-loading-indicator" aria-hidden="true">' . ll_tools_wordset_games_render_page_icon() . '</span>';
}

/** Shown on both sides of a level game's navigation until the game takes focus. */
function ll_tools_render_level_game_loading_dialog(string $back_url = ''): string {
    ob_start();
    ?>
    <dialog class="ll-level-game-loading" data-ll-level-game-loading aria-label="<?php esc_attr_e('Preparing game...', 'll-tools-text-domain'); ?>">
        <div class="ll-game-popup">
            <?php echo ll_tools_wordset_games_loading_indicator(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <span role="status"><?php esc_html_e('Preparing game...', 'll-tools-text-domain'); ?></span>
            <?php if ($back_url !== '') : ?>
                <a href="<?php echo esc_url($back_url); ?>" data-ll-level-game-cancel><?php esc_html_e('Cancel', 'll-tools-text-domain'); ?></a>
            <?php else : ?>
                <button type="button" data-ll-level-game-cancel><?php esc_html_e('Cancel', 'll-tools-text-domain'); ?></button>
            <?php endif; ?>
        </div>
    </dialog>
    <?php
    return (string) ob_get_clean();
}

const LL_TOOLS_BUBBLE_POP_CARD_COUNT = 4;
const LL_TOOLS_BUBBLE_POP_RECENT_WORD_LIMIT = 120;
const LL_TOOLS_BUBBLE_POP_CYCLE_WORD_LIMIT = 20000;

function ll_tools_wordset_games_min_word_count(): int {
    return max(5, (int) apply_filters('ll_tools_wordset_games_min_word_count', 5));
}

function ll_tools_wordset_games_round_options(): array {
    $raw_options = apply_filters('ll_tools_wordset_games_round_options', [20, 50, 100, 'all']);
    $options = [];

    foreach ((array) $raw_options as $raw_option) {
        if (is_string($raw_option) && strtolower(trim($raw_option)) === 'all') {
            $options['all'] = 'all';
            continue;
        }

        $count = (int) $raw_option;
        if ($count > 0) {
            $options[(string) $count] = $count;
        }
    }

    if (empty($options)) {
        $options['20'] = 20;
        $options['50'] = 50;
        $options['100'] = 100;
        $options['all'] = 'all';
    }

    return array_values($options);
}

function ll_tools_wordset_games_default_round_option() {
    $default = apply_filters('ll_tools_wordset_games_default_round_option', 50);
    if (is_string($default) && strtolower(trim($default)) === 'all') {
        return 'all';
    }

    $default = (int) $default;
    if ($default > 0) {
        return $default;
    }

    return 50;
}

/** Keep a bounded playable pool large enough for every numeric round length the selector offers. */
function ll_tools_wordset_games_default_launch_word_cap(): int {
    $finite_options = array_filter(ll_tools_wordset_games_round_options(), 'is_int');
    return max(60, ...array_values($finite_options ?: [0]));
}

function ll_tools_wordset_games_space_shooter_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    return max($minimum, (int) apply_filters('ll_tools_wordset_games_space_shooter_launch_word_cap', ll_tools_wordset_games_default_launch_word_cap()));
}

function ll_tools_wordset_games_bubble_pop_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    return max($minimum, (int) apply_filters('ll_tools_wordset_games_bubble_pop_launch_word_cap', ll_tools_wordset_games_default_launch_word_cap()));
}

function ll_tools_wordset_games_speaking_practice_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    return max($minimum, (int) apply_filters('ll_tools_wordset_games_speaking_practice_launch_word_cap', 60));
}

function ll_tools_wordset_games_speaking_stack_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    return max($minimum, (int) apply_filters('ll_tools_wordset_games_speaking_stack_launch_word_cap', 60));
}

function ll_tools_wordset_games_speaking_match_candidate_cap(): int {
    return max(1, (int) apply_filters('ll_tools_wordset_games_speaking_match_candidate_cap', 8));
}

function ll_tools_wordset_games_unscramble_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    return max($minimum, (int) apply_filters('ll_tools_wordset_games_unscramble_launch_word_cap', ll_tools_wordset_games_default_launch_word_cap()));
}

function ll_tools_wordset_games_lineup_min_sequence_length(): int {
    return max(2, min(60, (int) apply_filters('ll_tools_wordset_games_lineup_min_sequence_length', 3)));
}

function ll_tools_wordset_games_lineup_launch_sequence_cap(): int {
    return max(1, min(10, (int) apply_filters('ll_tools_wordset_games_lineup_launch_sequence_cap', 3)));
}

function ll_tools_wordset_games_lineup_launch_word_cap(): int {
    $minimum = ll_tools_wordset_games_lineup_min_sequence_length();
    return max($minimum, min(60, (int) apply_filters('ll_tools_wordset_games_lineup_launch_word_cap', 24)));
}

function ll_tools_wordset_games_unscramble_min_tile_count(): int {
    return max(2, (int) apply_filters('ll_tools_wordset_games_unscramble_min_tile_count', 3));
}

function ll_tools_wordset_games_unscramble_max_tile_count(): int {
    return max(
        ll_tools_wordset_games_unscramble_min_tile_count(),
        (int) apply_filters('ll_tools_wordset_games_unscramble_max_tile_count', 18)
    );
}

function ll_tools_wordset_games_unscramble_max_unit_count(): int {
    return max(
        ll_tools_wordset_games_unscramble_min_tile_count(),
        (int) apply_filters('ll_tools_wordset_games_unscramble_max_unit_count', 14)
    );
}

function ll_tools_wordset_games_speaking_isolation_max_duration_seconds(): float {
    return max(0.5, (float) apply_filters('ll_tools_wordset_games_speaking_isolation_max_duration_seconds', 3.25));
}

function ll_tools_wordset_games_speaking_isolation_max_word_count(): int {
    return max(1, (int) apply_filters('ll_tools_wordset_games_speaking_isolation_max_word_count', 2));
}

function ll_tools_wordset_games_render_page_icon(string $class = 'll-wordset-games-icon'): string {
    $class_attr = $class !== '' ? ' class="' . esc_attr($class) . '"' : '';
    return '<svg' . $class_attr . ' viewBox="0 0 256 256" width="18" height="18" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">'
        . '<path d="M72 88C52 88 38 102 34 122L26 162C22 184 38 202 58 202C70 202 80 197 88 188L102 172H154L168 188C176 197 186 202 198 202C218 202 234 184 230 162L222 122C218 102 204 88 184 88H72Z" fill="#2F3B52"/>'
        . '<rect x="72" y="114" width="14" height="40" rx="4" fill="#FFFFFF"/>'
        . '<rect x="59" y="127" width="40" height="14" rx="4" fill="#FFFFFF"/>'
        . '<circle cx="178" cy="121" r="10" fill="#FFFFFF"/>'
        . '<circle cx="196" cy="139" r="10" fill="#FFFFFF"/>'
        . '<circle cx="160" cy="139" r="10" fill="#FFFFFF"/>'
        . '<circle cx="178" cy="157" r="10" fill="#FFFFFF"/>'
        . '<rect x="112" y="124" width="14" height="8" rx="4" fill="#D9E2F2"/>'
        . '<rect x="130" y="124" width="14" height="8" rx="4" fill="#D9E2F2"/>'
        . '</svg>';
}

/** Animated cards use their exact opening frames for the still preview. */
function ll_tools_wordset_games_preview_assets(): array {
    return [
        'space-shooter' => 'media/game-preview-space-shooter-opening.webp',
        'bubble-pop' => 'media/game-preview-bubble-pop-opening.webp',
        'frog-pond' => 'media/game-preview-frog-pond.webp',
        'dragon-hatchery' => 'media/game-preview-dragon-hatchery.webp',
        'hungry-monsters' => 'media/game-preview-hungry-monsters-apple.webp',
        'word-rush' => 'media/game-preview-word-rush.webp',
        'line-up' => 'media/game-preview-line-up-opening.webp',
        'unscramble' => 'media/game-preview-unscramble-opening.webp',
        'busy-pictures' => 'media/game-preview-busy-pictures-cow-opening.webp',
        'speaking-stack' => 'media/game-preview-speaking-stack-drop-opening.webp',
        'speaking-practice' => 'media/game-preview-speaking-practice.webp',
    ];
}

/** These clips hold the outcome for a second and fade back to the opening. */
function ll_tools_wordset_games_motion_preview_assets(): array {
    return [
        'space-shooter' => 'media/game-preview-space-shooter-loop.webp',
        'bubble-pop' => 'media/game-preview-bubble-pop-loop.webp',
        'line-up' => 'media/game-preview-line-up-loop.webp',
        'unscramble' => 'media/game-preview-unscramble-loop.webp',
        'busy-pictures' => 'media/game-preview-busy-pictures-cow-loop.webp',
        'speaking-stack' => 'media/game-preview-speaking-stack-drop-loop.webp',
    ];
}

function ll_tools_wordset_games_render_preview_media(string $slug, bool $defer_motion): string {
    $asset = ll_tools_wordset_games_preview_assets()[$slug] ?? '';
    $preview = $asset !== ''
        ? '<img src="' . esc_url(LL_TOOLS_BASE_URL . $asset) . '" width="640" height="400" alt="" loading="lazy" decoding="async">'
        : ll_tools_wordset_games_render_game_icon($slug, 'll-wordset-game-card__icon-svg');
    $motion = ll_tools_wordset_games_motion_preview_assets()[$slug] ?? '';
    if ($motion !== '') {
        $source_attr = $defer_motion ? 'data-ll-game-preview-motion' : 'srcset';
        $preview = '<picture><source type="image/webp" media="(prefers-reduced-motion: no-preference)" ' . $source_attr . '="'
            . esc_url(LL_TOOLS_BASE_URL . $motion) . '">' . $preview . '</picture>';
    }
    return $preview;
}

function ll_tools_wordset_games_render_catalog_preview(string $slug): string {
    return '<div class="ll-wordset-game-card__preview">'
        . ll_tools_wordset_games_render_preview_media($slug, defer_motion: true) . '</div>';
}

function ll_tools_wordset_games_render_game_icon(string $slug, string $class = 'll-wordset-games-icon'): string {
    $glyph = match (sanitize_key($slug)) {
        'bubble-pop' =>
            '<path d="M14.3 4.3a8.2 8.2 0 1 0 6 6.3" fill="#B9DDE7" stroke="#283F54" stroke-width="1.65"/>'
            . '<path d="M6.8 11a4.9 4.9 0 0 1 3.8-3.9" stroke="#FFF" stroke-width="1.9"/>'
            . '<path d="m16.8 4.5.8-2.1m1.5 4.1 2.5-1.4m-1.4 4.2 2.2.1" stroke="#A46D23" stroke-width="1.65"/>',
        'unscramble' =>
            '<rect x="2" y="3" width="8.7" height="10.7" rx="1.9" fill="#F1CD82" stroke="#283F54" stroke-width="1.55"/>'
            . '<rect x="13.3" y="7" width="8.7" height="10.7" rx="1.9" fill="#3B7790" stroke="#283F54" stroke-width="1.55"/>'
            . '<path d="M7.9 7.1v3.8m-.1-1.9a1.55 1.55 0 1 0-3.1 0 1.55 1.55 0 0 0 3.1 0" stroke="#283F54" stroke-width="1.45"/>'
            . '<path d="M16.1 9.7v5.1m0-1.9a1.6 1.6 0 1 1 3.2 0 1.6 1.6 0 0 1-3.2 0" stroke="#FFF" stroke-width="1.45"/>'
            . '<path d="M4.7 17.3a11 11 0 0 0 8.2 4m-1.5-2 1.6 2.1-2.3.9" stroke="#A46D23" stroke-width="1.6"/>',
        'line-up' =>
            '<rect x="1.4" y="4.7" width="5.9" height="10.6" rx="1.3" fill="#B3DCD4" stroke="#32716A" stroke-width="1.3"/>'
            . '<rect x="9.1" y="4.7" width="5.9" height="10.6" rx="1.3" fill="#4B9D91" stroke="#28655E" stroke-width="1.3"/>'
            . '<rect x="16.8" y="4.7" width="5.9" height="10.6" rx="1.3" fill="#305E71" stroke="#254A5A" stroke-width="1.3"/>'
            . '<circle cx="4.35" cy="10" r="1.1" fill="#2C5C55"/>'
            . '<path d="M12 8.3h.01M12 11.7h.01M19.75 7h.01M19.75 10h.01M19.75 13h.01" stroke="#FFF" stroke-width="1.95"/>'
            . '<path d="M2.5 19.7h18.8m-2.4-2.1 2.5 2.1-2.5 2.1" stroke="#906522" stroke-width="1.65"/>',
        'busy-pictures' =>
            '<rect x="1.75" y="3.5" width="20.5" height="17" rx="2.8" fill="#D7F0EB" stroke="#283F54" stroke-width="1.45"/>'
            . '<circle cx="17.5" cy="8.35" r="2.1" fill="#DCA845"/>'
            . '<path d="M3.4 17.1c3.9-1.45 6.8-.25 9.4.15 2.6.4 4.7-.3 7.8-1.25v2.1c0 .5-.4.9-.9.9H4.3c-.5 0-.9-.4-.9-.9Z" fill="#78AB9D"/>'
            . '<path d="M5.45 13.2 9.7 9.45l4.2 3.75v4.45H5.45Z" fill="#E9EEF0" stroke="#28655E" stroke-width="1.35"/>'
            . '<path d="M8.7 17.5v-2.45a.95.95 0 0 1 1.9 0v2.45" stroke="#28655E" stroke-width="1.25"/>',
        'speaking-practice' =>
            '<rect x="7.8" y="1.8" width="8.4" height="12.7" rx="4.2" fill="#337F81" stroke="#254E5E" stroke-width="1.5"/>'
            . '<path d="M8.8 7.4h2.3m-2.3 3.1h2.3" stroke="#D7EEEB" stroke-width="1.5"/>'
            . '<path d="M4.8 10.2a7.2 7.2 0 0 0 14.4 0M12 17.6v3.5m-3.7.4h7.4" stroke="#2C465D" stroke-width="2.1"/>',
        'speaking-stack' =>
            '<rect x="2.1" y="13.25" width="9.25" height="8.75" rx="1.8" fill="#E4B763" stroke="#896A31" stroke-width="1.4"/>'
            . '<rect x="12.65" y="13.25" width="9.25" height="8.75" rx="1.8" fill="#5A889B" stroke="#283F54" stroke-width="1.4"/>'
            . '<rect x="4.8" y="2.5" width="10.6" height="9.3" rx="1.9" fill="#78AB9D" stroke="#28655E" stroke-width="1.4" transform="rotate(-8 10.1 7.15)"/>'
            . '<path d="m7.2 8.2 2.3-2.65 2.6 2.65" stroke="#FFF" stroke-width="1.4"/>'
            . '<path d="M17.55 6.15a2.2 2.2 0 0 1 0 3.05m2.15-4.55a4.4 4.4 0 0 1 0 6.05" stroke="#283F54" stroke-width="1.55"/>',
        default =>
            '<path d="m8.2 18.2 1.1 4.1 1.2-4.1m3 0 1.2 4.1 1.1-4.1" fill="#48ACD1"/>'
            . '<path d="m9.8 9.2-6.7 5.5-1.4 4 6.9-2.1.5 2.4h5.8l.5-2.4 6.9 2.1-1.4-4-6.7-5.5Z" fill="#516879" stroke="#283F54" stroke-width="1.4"/>'
            . '<path d="m3.8 16.6 3.9-2.3m8.6 0 3.9 2.3" stroke="#E3B456" stroke-width="1.6"/>'
            . '<path d="M12 1.6c2.5 3 3.6 7 3.2 11.3l-.5 4.5H9.3l-.5-4.5C8.4 8.6 9.5 4.6 12 1.6Z" fill="#E9EEF0" stroke="#283F54" stroke-width="1.4"/>'
            . '<path d="M12 5.7c1.1 1.5 1.7 3.2 1.6 5.2l-1.6.8-1.6-.8c-.1-2 .5-3.7 1.6-5.2Z" fill="#48ACD1" stroke="#335F78" stroke-width="1"/>',
    };

    $class_attr = $class !== '' ? ' class="' . esc_attr($class) . '"' : '';
    return '<svg' . $class_attr . ' viewBox="0 0 24 24" width="18" height="18" xmlns="http://www.w3.org/2000/svg" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . $glyph . '</svg>';
}

function ll_tools_wordset_games_render_icon(string $class = 'll-wordset-games-icon'): string {
    return ll_tools_wordset_games_render_game_icon('space-shooter', $class);
}

function ll_tools_wordset_games_render_bubble_icon(string $class = 'll-wordset-games-icon'): string {
    return ll_tools_wordset_games_render_game_icon('bubble-pop', $class);
}

function ll_tools_wordset_games_render_unscramble_icon(string $class = 'll-wordset-games-icon'): string {
    return ll_tools_wordset_games_render_game_icon('unscramble', $class);
}

function ll_tools_wordset_games_render_lineup_icon(string $class = 'll-wordset-games-icon'): string {
    return ll_tools_wordset_games_render_game_icon('line-up', $class);
}

function ll_tools_wordset_games_render_speaking_icon(string $class = 'll-wordset-games-icon'): string {
    return ll_tools_wordset_games_render_game_icon('speaking-practice', $class);
}

function ll_tools_wordset_games_render_speaking_stack_icon(string $class = 'll-wordset-games-icon'): string {
    return ll_tools_wordset_games_render_game_icon('speaking-stack', $class);
}

/** Prefer the course's first lesson, then look ahead for a playable owned lesson.
 * Only cache completed reads for this request. Never persist a learner-specific choice.
 */
function ll_tools_wordset_games_auto_starter(int $wordset_id, int $uid, string $slug, ?bool &$complete = null): int {
    static $starters = [];
    if (!ll_tools_wordset_auto_picture_games($wordset_id, $complete)) { return 0; }
    $preferred = (int) ll_tools_get_checked_term_meta($wordset_id, LL_TOOLS_WORDSET_STARTER_LESSON_META, $complete);
    if (!$complete) { return 0; }
    $uid = $uid ?: get_current_user_id();
    $minimum = ll_tools_wordset_games_min_word_count();
    $key = implode(':', [get_current_blog_id(), $wordset_id, $uid, $slug, $preferred, $minimum,
        wp_cache_get_last_changed('terms'), wp_cache_get_last_changed('posts')]);
    if (isset($starters[$key])) { return $starters[$key]; }
    $lessons = ll_tools_wordset_games_visible_categories(
        $wordset_id, $uid, $slug, $complete, min_picture_words: $minimum
    );
    if (!$complete) { return 0; }
    $ids = array_map('intval', array_column($lessons, 'id'));
    if ($preferred && in_array($preferred, $ids, true)) {
        $ids = array_unique(array_merge([$preferred], $ids));
    }
    $remaining = 12;
    foreach ($ids as $id) {
        $owner = ll_tools_get_category_wordset_owner_id($id, $complete);
        if (!$complete) { return 0; }
        if ($owner !== $wordset_id) { continue; }
        if ($slug === 'bubble-pop') {
            $caption = ll_tools_wordset_games_category_has_caption($id, $wordset_id, $complete);
            if (!$complete) { return 0; }
            if ($caption) { continue; }
        }
        if (!$remaining--) { break; }
        $words = ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, $id, 64, 0, $complete, true);
        if (!$complete) { return 0; }
        if (count($words) < $minimum) { continue; }
        $rows = ll_tools_wordset_games_collect_practice_candidate_rows_for_word_ids($words, $uid, [$id], $complete);
        if (!$complete) { return 0; }
        if ($slug === 'bubble-pop' && count($rows) >= $minimum) {
            $captioned = ll_tools_wordset_games_bubble_captioned_words(array_column($rows, 'id'), $wordset_id, $complete);
            if (!$complete) { return 0; }
            $rows = array_filter($rows, static fn($row) => !isset($captioned[$row['id']]));
        }
        if (count($rows) >= $minimum) { return $starters[$key] = $id; }
    }
    return $starters[$key] = 0;
}

/** A configured starter always takes precedence, including an explicit opt-out. */
function ll_tools_wordset_games_picture_starter(int $wordset_id, bool $allow_automatic = true): int {
    if ($wordset_id <= 0) { return 0; }
    $saved = ll_tools_get_checked_term_meta($wordset_id, 'll_tools_picture_games_starter_category_id', $complete);
    if (!$complete) { return 0; }
    if ($saved === '') {
        return $allow_automatic ? ll_tools_wordset_games_auto_starter($wordset_id, get_current_user_id(), 'bubble-pop') : 0;
    }
    $id = filter_var($saved, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id && ll_tools_get_category_wordset_owner_id($id, $complete) === $wordset_id && $complete ? $id : 0;
}

/** Scope public course games separately from the original site's reviewed decks and demos. */
function ll_tools_course_picture_game_term(int $wordset_id): ?WP_Term {
    if ($wordset_id <= 0) { return null; }
    $bingol = ll_tools_bingol_picture_game_term($wordset_id);
    if ($bingol) { return $bingol; }
    $term = get_term($wordset_id, 'wordset');
    if (!$term instanceof WP_Term || !ll_tools_user_can_view_wordset($term)) { return null; }
    // A small course may have six valid Rush choices across two short lessons,
    // or a gender pair, without five pictures in any one lesson for Dragon.
    $saved = ll_tools_get_checked_term_meta($wordset_id, 'll_tools_picture_games_starter_category_id', $complete);
    if (!$complete) { return null; }
    $enabled = $saved !== '' ? ll_tools_wordset_games_picture_starter($wordset_id, false)
        : ($term->count > 0 && ll_tools_wordset_auto_picture_games($wordset_id));
    return $enabled ? $term : null;
}

/** Older picture courses can have no lesson switches. As in Frog Pond, an
 * explicitly empty selection still excludes the entire lesson. New courses
 * already supply their defaults through the owned lesson's Bubble Pop setting.
 */
function ll_tools_course_picture_game_lesson_scope(WP_Term $term): string {
    return !ll_tools_is_bingol_game_wordset($term) && ll_tools_wordset_games_picture_starter((int) $term->term_id, false)
        ? 'frog-pond' : 'bubble-pop';
}

/** Public games only read published words. Hosted speaking, scores and level sessions keep their own access checks. */
function ll_tools_wordset_games_guest_can_play(string $slug, int $wordset_id = 0): bool {
    if ($slug === 'word-rush') {
        return ll_tools_course_picture_game_term($wordset_id) !== null;
    }
    if ($slug === 'hungry-monsters') {
        $term = ll_tools_course_picture_game_term($wordset_id);
        return $term && ll_tools_bingol_monsters_available($term);
    }
    if ($slug === 'dragon-hatchery') {
        return ll_tools_wordset_games_picture_starter($wordset_id) > 0 || ll_tools_bingol_picture_game_term($wordset_id);
    }
    return in_array($slug, ['space-shooter', 'bubble-pop', 'frog-pond', 'unscramble', 'line-up'], true);
}

function ll_tools_wordset_games_base_catalog(?int $user_id = null, int $wordset_id = 0): array {
    $cards = [
        'space-shooter' => [
            'slug' => 'space-shooter',
            'title' => __('Space Shooter', 'll-tools-text-domain'),
            'description' => __('Hear the word. Blast the matching picture.', 'll-tools-text-domain'),
        ],
        'bubble-pop' => [
            'slug' => 'bubble-pop',
            'title' => __('Bubble Pop', 'll-tools-text-domain'),
            'description' => __('Hear the word. Pop the matching bubble.', 'll-tools-text-domain'),
        ],
        'frog-pond' => [
            'slug' => 'frog-pond',
            'title' => __('Frog Pond', 'll-tools-text-domain'),
            'description' => __('Listen and choose the matching lily pad to cross the pond.', 'll-tools-text-domain'),
        ],
    ];
    $course = ll_tools_course_picture_game_term($wordset_id);
    if ($course && (ll_tools_is_bingol_game_wordset($course) || ll_tools_wordset_games_picture_starter($wordset_id))) {
        $cards['dragon-hatchery'] = [
            'slug' => 'dragon-hatchery',
            'title' => __('Dragon Hatchery', 'll-tools-text-domain'),
            'description' => __('Listen and choose the matching picture to hatch each dragon.', 'll-tools-text-domain'),
        ];
    }
    if ($course && ll_tools_bingol_monsters_available($course, $user_id)) {
        $cards['hungry-monsters'] = [
            'slug' => 'hungry-monsters',
            'title' => __('Hungry Monsters', 'll-tools-text-domain'),
            'description' => __('Listen for gender', 'll-tools-text-domain'),
        ];
    }
    if ($course) {
        // Keep the listening games together ahead of the practice cards.
        $cards = array_intersect_key($cards, array_flip(['frog-pond', 'dragon-hatchery', 'hungry-monsters'])) + $cards;
    }
    if (ll_tools_is_young_child_profile($user_id)) {
        unset($cards['space-shooter']);
    }
    return $cards;
}

/** Initial card labels only. The bootstrap checks which games and words this learner can play. */
function ll_tools_wordset_games_shell_catalog(bool $include_native_speaking = true, ?int $user_id = null, int $wordset_id = 0): array {
    $cards = ll_tools_wordset_games_base_catalog($user_id, $wordset_id);
    $course = ll_tools_course_picture_game_term($wordset_id);
    if ($course && (isset($cards['space-shooter']) || ll_tools_is_bingol_game_wordset($course))) {
        $text = ll_tools_word_rush_text();
        $cards['word-rush'] = [
            'slug' => 'word-rush',
            'title' => $text['title'],
            'description' => $text['instructions'],
        ];
    }
    if (!isset($cards['space-shooter'])) {
        return $cards;
    }
    $cards += [
        'unscramble' => [
            'slug' => 'unscramble',
            'title' => __('Unscramble', 'll-tools-text-domain'),
            'description' => __('See the clue. Put the letters back in order.', 'll-tools-text-domain'),
        ],
        'line-up' => [
            'slug' => 'line-up',
            'title' => __('Line Up', 'll-tools-text-domain'),
            'description' => __('Put the cards in the correct order.', 'll-tools-text-domain'),
        ],
    ];
    if ($include_native_speaking) {
        $cards['speaking-stack'] = [
            'slug' => 'speaking-stack',
            'title' => __('Word Stack', 'll-tools-text-domain'),
            'description' => __('Say the picture before the stack reaches the top.', 'll-tools-text-domain'),
        ];
    }
    return $cards;
}

function ll_tools_wordset_games_default_catalog(bool $include_native_speaking = true): array {
    $wordset_term = function_exists('ll_tools_get_wordset_page_term') ? ll_tools_get_wordset_page_term() : null;
    if ($wordset_term instanceof WP_Term && !is_wp_error($wordset_term)) {
        return ll_tools_wordset_games_build_catalog((int) $wordset_term->term_id, get_current_user_id(), false, null, $include_native_speaking);
    }

    return ll_tools_wordset_games_base_catalog();
}

/** The game opens within the original tap and stays on the wordset page. */
function ll_tools_render_young_child_game_shortcuts(int $wordset_id, bool $bubble, string $all_games_url = ''): void {
    $young_child = ll_tools_is_young_child_profile();
    $middle_child = ll_tools_is_middle_child_profile();
    if ((!$young_child && !$middle_child) || !ll_tools_user_can_view_wordset($wordset_id)) {
        return;
    }
    $show_all_games = $middle_child && $all_games_url !== '';
    $busy = ll_tools_busy_pictures_frontend_catalog($wordset_id);
    $picture_starter = ll_tools_wordset_games_picture_starter($wordset_id) || ll_tools_bingol_picture_game_term($wordset_id);
    if (!$bubble && !$busy && !$show_all_games && !$picture_starter) {
        return;
    }
    $games = [];
    if ($busy) {
        ll_tools_zipa_enqueue_games($wordset_id, true);
        $busy['preReader'] = $young_child;
        ll_tools_busy_pictures_enqueue($busy);
        $games['busy-pictures'] = $busy['text']['title'];
    }
    if ($bubble || $picture_starter) {
        $cards = ll_tools_wordset_games_base_catalog(wordset_id: $wordset_id);
        if ($bubble) {
            $games['bubble-pop'] = $cards['bubble-pop']['title'];
        }
        $games['frog-pond'] = $cards['frog-pond']['title'];
        foreach (['dragon-hatchery', 'hungry-monsters'] as $slug) {
            if ($slug === 'hungry-monsters' && isset($cards[$slug]) && !ll_tools_bingol_picture_game_term($wordset_id)) {
                $term = ll_tools_course_picture_game_term($wordset_id);
                if (!$term || !ll_tools_hungry_monsters_can_start($term)) { continue; }
            }
            if (isset($cards[$slug])) {
                $games[$slug] = $cards[$slug]['title'];
            }
        }
    }
    ?>
    <div class="ll-wordset-young-games" data-ll-young-child-games>
        <?php if ($games) : ?>
            <div class="ll-wordset-young-games__cards">
                <?php foreach ($games as $slug => $title) : ?>
                    <div class="ll-wordset-young-game"<?php if ($slug === 'busy-pictures') : ?> data-ll-busy-pictures-card<?php endif; ?>>
                        <button class="ll-wordset-young-game__button" type="button" aria-haspopup="dialog" aria-label="<?php echo esc_attr($title); ?>" <?php if ($slug === 'busy-pictures') : ?>data-ll-busy-pictures-open<?php else : ?>data-ll-young-<?php echo esc_attr($slug); ?><?php endif; ?>>
                            <span class="ll-wordset-young-game__image" aria-hidden="true">
                                <?php echo ll_tools_wordset_games_render_preview_media($slug, defer_motion: false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </span>
                            <span class="ll-wordset-young-game__play" aria-hidden="true">
                                <svg viewBox="0 0 24 24" focusable="false"><path fill="currentColor" d="M8.2 5.6a1.1 1.1 0 0 1 1.7-.9l10 6.4a1.1 1.1 0 0 1 0 1.8l-10 6.4a1.1 1.1 0 0 1-1.7-.9z"/></svg>
                            </span>
                        </button>
                        <?php if ($slug === 'busy-pictures') : ?><span class="screen-reader-text" role="status" data-ll-busy-pictures-status hidden></span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($show_all_games) : ?>
            <a class="ll-wordset-link-chip ll-wordset-link-chip--games ll-wordset-young-games__all" href="<?php echo esc_url($all_games_url); ?>">
                <span class="ll-wordset-link-chip__icon" aria-hidden="true"><?php echo ll_tools_wordset_games_render_page_icon('ll-wordset-games-link-icon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <span><?php esc_html_e('All games', 'll-tools-text-domain'); ?></span>
            </a>
        <?php endif; ?>
    </div>
    <?php
    if ($bubble || $picture_starter) {
        echo ll_tools_render_wordset_games_shell([
            'wordset_term' => ll_tools_resolve_wordset_term($wordset_id),
            'young_direct' => true,
            'direct_with_text' => $middle_child,
        ]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}

function ll_tools_wordset_games_current_user_can_manage_settings(int $wordset_id, int $user_id = 0): bool {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0 || $uid <= 0) {
        return false;
    }

    if (function_exists('ll_tools_user_can_manage_wordset_content')) {
        return ll_tools_user_can_manage_wordset_content($wordset_id, $uid);
    }

    return user_can($uid, 'manage_options');
}

function ll_tools_wordset_games_get_speaking_hidden_notice(int $wordset_id, int $user_id = 0, array $args = []): array {
    $default = [
        'show' => false,
        'reason_code' => '',
        'message' => '',
        'settings_url' => '',
        'settings_label' => '',
    ];

    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0 || !ll_tools_wordset_games_current_user_can_manage_settings($wordset_id, $uid)) {
        return $default;
    }

    if (!function_exists('ll_tools_get_wordset_speaking_game_config')) {
        return $default;
    }

    $settings_url = trim((string) ($args['settings_url'] ?? ''));
    $settings_label = __('Open speaking settings', 'll-tools-text-domain');
    $config = ll_tools_get_wordset_speaking_game_config([$wordset_id], true);
    if (!is_array($config) || !empty($config['enabled'])) {
        return $default;
    }

    $reason_code = '';
    $message = '';
    if (empty($config['enabled_flag'])) {
        $reason_code = 'speaking_disabled';
        $message = __('Word Stack is hidden because speech scoring is turned off for this word set.', 'll-tools-text-domain');
    } elseif (empty($config['compatible'])) {
        $reason_code = 'speaking_configuration_incompatible';
        $compatibility_message = trim((string) ($config['compatibility_message'] ?? ''));
        $message = $compatibility_message !== ''
            ? sprintf(
                /* translators: %s: speaking configuration compatibility problem */
                __('Word Stack is hidden because the current speech scoring configuration is incompatible: %s', 'll-tools-text-domain'),
                $compatibility_message
            )
            : __('Word Stack is hidden because the current speech scoring configuration is incompatible.', 'll-tools-text-domain');
    } else {
        $reason_code = 'speaking_configuration_incomplete';
        $message = __('Word Stack is hidden because the current speech scoring configuration is incomplete for this word set.', 'll-tools-text-domain');
    }

    return [
        'show' => ($message !== ''),
        'reason_code' => $reason_code,
        'message' => $message,
        'settings_url' => $settings_url,
        'settings_label' => $settings_label,
    ];
}

function ll_tools_wordset_games_categories_for_wordset(
    int $wordset_id,
    ?bool &$complete = null,
    ?string &$source_operation = null,
    int $min_picture_words = 0
): array {
    global $wpdb;

    $complete = true;
    $source_operation = '';
    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0) {
        return [];
    }

    $category_ids_complete = true;
    $category_ids_operation = '';
    $category_ids = ll_tools_wordset_games_category_ids_for_wordset(
        $wordset_id,
        $category_ids_complete,
        $category_ids_operation,
        $min_picture_words
    );
    if (!$category_ids_complete) {
        $complete = false;
        $source_operation = $category_ids_operation !== ''
            ? $category_ids_operation
            : 'category_id_query';
        return [];
    }
    if (empty($category_ids)) {
        return [];
    }

    $wpdb->last_error = '';
    $terms = get_terms([
        'taxonomy' => 'word-category',
        'hide_empty' => false,
        'include' => $category_ids,
    ]);
    $terms_query_failed = is_wp_error($terms) || (string) $wpdb->last_error !== '';
    $wpdb->last_error = '';
    if ($terms_query_failed || !is_array($terms)) {
        $complete = false;
        $source_operation = 'category_terms_query';
        return [];
    }

    $terms = array_values(array_filter($terms, static function ($term): bool {
        return ($term instanceof WP_Term)
            && $term->taxonomy === 'word-category'
            && (string) $term->slug !== 'uncategorized';
    }));
    if (empty($terms)) {
        return [];
    }

    if (function_exists('ll_tools_filter_category_terms_for_user')) {
        $visibility_complete = true;
        $terms = ll_tools_filter_category_terms_for_user($terms, 0, $visibility_complete);
        if (!$visibility_complete) {
            $complete = false;
            $source_operation = 'category_visibility';
            return [];
        }
    }
    if (empty($terms)) {
        return [];
    }

    $category_name_map = [];
    $category_ids = [];
    $terms_by_id = [];
    foreach ($terms as $term) {
        if (!($term instanceof WP_Term)) {
            continue;
        }

        $category_id = (int) $term->term_id;
        if ($category_id <= 0) {
            continue;
        }

        $category_ids[] = $category_id;
        $category_name_map[$category_id] = (string) $term->name;
        $terms_by_id[$category_id] = $term;
    }

    if (empty($category_ids)) {
        return [];
    }

    if (function_exists('ll_tools_wordset_sort_category_ids')) {
        $category_ids = ll_tools_wordset_sort_category_ids(
            $category_ids,
            $wordset_id,
            ['category_name_map' => $category_name_map]
        );
    }

    $level_info = function_exists('ll_tools_wordset_get_prereq_level_info')
        ? ll_tools_wordset_get_prereq_level_info($wordset_id, $category_ids)
        : ['has_cycle' => false, 'levels' => []];
    $levels = (is_array($level_info) && isset($level_info['levels']) && is_array($level_info['levels']))
        ? $level_info['levels']
        : [];
    $prereq_mode = function_exists('ll_tools_wordset_get_category_ordering_mode')
        ? (ll_tools_wordset_get_category_ordering_mode($wordset_id) === 'prerequisite')
        : false;

    $categories = [];
    foreach ($category_ids as $category_id) {
        if (!isset($terms_by_id[$category_id])) {
            continue;
        }

        $term = $terms_by_id[$category_id];
        $row = [
            'id' => (int) $term->term_id,
            'name' => (string) $term->name,
            'slug' => (string) $term->slug,
        ];
        if ($prereq_mode && empty($level_info['has_cycle'])) {
            $row['logical_order_level'] = (int) ($levels[$category_id] ?? 0);
        }
        $categories[] = $row;
    }

    return $categories;
}

/** Coarse filter for picker counts and bounded starter reads. Always verify the returned media. */
function ll_tools_wordset_games_picture_media_sql(): string {
    global $wpdb;
    return " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} image_ref
                           WHERE image_ref.post_id = p.ID
                             AND image_ref.meta_key IN ('_thumbnail_id', '_ll_autopicked_image_id')
                             AND CAST(image_ref.meta_value AS UNSIGNED) > 0)
              AND EXISTS (SELECT 1 FROM {$wpdb->posts} audio
                           WHERE audio.post_parent = p.ID AND audio.post_type = 'word_audio' AND audio.post_status = 'publish')";
}

function ll_tools_wordset_games_category_ids_for_wordset(
    int $wordset_id,
    ?bool &$complete = null,
    ?string &$source_operation = null,
    int $min_picture_words = 0
): array {
    global $wpdb;

    $complete = true;
    $source_operation = '';
    $wordset_id = max(0, $wordset_id);
    if ($wordset_id <= 0) {
        return [];
    }

    $sql = $wpdb->prepare(
        "
        SELECT DISTINCT category_tt.term_id
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} wordset_rel
            ON wordset_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} wordset_tt
            ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
            AND wordset_tt.taxonomy = %s
            AND wordset_tt.term_id = %d
        INNER JOIN {$wpdb->term_relationships} category_rel
            ON category_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} category_tt
            ON category_tt.term_taxonomy_id = category_rel.term_taxonomy_id
            AND category_tt.taxonomy = %s
        WHERE p.post_type = %s
            AND p.post_status = %s
        ",
        'wordset',
        $wordset_id,
        'word-category',
        'words',
        'publish'
    );

    if ($min_picture_words > 0) {
        // Cheap upper bound for the lesson picker. Check actual media, child
        // restrictions and caption conflicts only for the selected lesson.
        $sql .= ll_tools_wordset_games_picture_media_sql() . $wpdb->prepare(
            " GROUP BY category_tt.term_id HAVING COUNT(DISTINCT p.ID) >= %d",
            $min_picture_words
        );
    }

    $wpdb->last_error = '';
    $category_ids = $wpdb->get_col($sql);
    $query_failed = (string) $wpdb->last_error !== '';
    $wpdb->last_error = '';
    if ($query_failed) {
        $complete = false;
        $source_operation = 'category_id_query';
        return [];
    }

    return array_values(array_unique(array_filter(array_map('intval', (array) $category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    })));
}

function ll_tools_wordset_games_visible_categories(
    int $wordset_id,
    int $user_id = 0,
    string $game_slug = '',
    ?bool &$complete = null,
    ?string &$source_operation = null,
    ?array $offline_category_ids = null,
    int $min_picture_words = 0
): array {
    $complete = true;
    $source_operation = '';
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $game_slug = sanitize_key($game_slug);
    if ($wordset_id <= 0) {
        return [];
    }

    $categories_payload = ll_tools_wordset_games_categories_for_wordset(
        $wordset_id,
        $complete,
        $source_operation,
        $min_picture_words
    );
    if (!$complete) {
        return [];
    }
    if (empty($categories_payload)) {
        return [];
    }

    // Restrict the candidate list before game-specific checks and launch caps.
    $category_scope = apply_filters('ll_tools_wordset_games_candidate_category_ids', null, $wordset_id);
    if (is_array($category_scope)) {
        $scope = array_fill_keys(array_map('intval', $category_scope), true);
        $categories_payload = array_values(array_filter($categories_payload, static fn($row): bool =>
            is_array($row) && isset($scope[(int) ($row['id'] ?? 0)])));
    }

    if ($game_slug !== '' && function_exists('ll_tools_is_category_enabled_for_game')) {
        $enabled_categories = [];
        foreach ($categories_payload as $row) {
            $category_id = is_array($row) ? (int) ($row['id'] ?? 0) : 0;
            if ($category_id <= 0) {
                continue;
            }

            $enabled_games_complete = true;
            // Older courses often have no game settings at all. Picture games
            // may use these lessons. Respect explicit exclusions,
            // including empty arrays and settings inherited from a source lesson.
            if ($game_slug === 'frog-pond') {
                $category = ll_tools_resolve_word_category_term($category_id, $enabled_games_complete);
                if (!$category instanceof WP_Term || !$enabled_games_complete) {
                    $complete = false;
                    $source_operation = 'category_enabled_games';
                    return [];
                }
                $settings = ll_tools_get_category_meta_with_source_fallback(
                    $category, LL_TOOLS_CATEGORY_ENABLED_GAMES_META_KEY, false, $enabled_games_complete
                );
                $enabled = $settings === '' || in_array('bubble-pop', ll_tools_normalize_category_enabled_games($settings), true);
            } else {
                $enabled = ll_tools_is_category_enabled_for_game($category_id, $game_slug, $enabled_games_complete);
            }
            if ($enabled) {
                $enabled_categories[] = $row;
            }
            if (!$enabled_games_complete) {
                $complete = false;
                $source_operation = 'category_enabled_games';
                return [];
            }
        }
        $categories_payload = array_values($enabled_categories);
    }
    if (
        $game_slug === 'unscramble'
        && function_exists('ll_tools_wordset_hide_lesson_text_for_non_text_quiz')
        && ll_tools_wordset_hide_lesson_text_for_non_text_quiz($wordset_id)
    ) {
        return [];
    }
    if (empty($categories_payload)) {
        return [];
    }

    if ($offline_category_ids !== null) {
        $allowed = array_fill_keys($offline_category_ids, true);
        return array_values(array_filter($categories_payload, static function (array $row) use ($allowed): bool {
            return isset($allowed[(int) $row['id']]);
        }));
    }

    if (function_exists('ll_tools_user_progress_category_ids_in_scope')) {
        $goals = function_exists('ll_tools_get_user_study_goals') && $uid > 0
            ? ll_tools_get_user_study_goals($uid)
            : [];
        $visible_ids = ll_tools_user_progress_category_ids_in_scope($categories_payload, [], $goals, false);
        $visible_lookup = array_fill_keys($visible_ids, true);
        return array_values(array_filter($categories_payload, static function ($row) use ($visible_lookup): bool {
            return isset($visible_lookup[(int) $row['id']]);
        }));
    }

    return $categories_payload;
}

function ll_tools_wordset_games_has_enabled_categories(int $wordset_id, int $user_id = 0): bool {
    static $request_cache = [];

    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0) {
        return false;
    }

    $cache_key = $wordset_id . ':' . $uid;
    if (array_key_exists($cache_key, $request_cache)) {
        return (bool) $request_cache[$cache_key];
    }

    if (!function_exists('ll_tools_get_category_game_slugs') || !function_exists('ll_tools_is_category_enabled_for_game')) {
        $request_cache[$cache_key] = false;
        return false;
    }

    $categories_payload = ll_tools_wordset_games_categories_for_wordset($wordset_id);
    $game_slugs = ll_tools_is_young_child_profile($uid) ? ['bubble-pop']
        : array_values(array_filter(array_map('sanitize_key', ll_tools_get_category_game_slugs())));

    foreach ($categories_payload as $row) {
        $category_id = is_array($row) ? (int) ($row['id'] ?? 0) : 0;
        if ($category_id <= 0) {
            continue;
        }

        foreach ($game_slugs as $game_slug) {
            if ($game_slug !== '' && ll_tools_is_category_enabled_for_game($category_id, $game_slug)) {
                $request_cache[$cache_key] = true;
                return true;
            }
        }
    }

    $request_cache[$cache_key] = false;
    return false;
}

function ll_tools_wordset_games_visible_category_ids(
    int $wordset_id,
    int $user_id = 0,
    string $game_slug = '',
    ?bool &$complete = null,
    ?string &$source_operation = null
): array {
    return array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, ll_tools_wordset_games_visible_categories(
        $wordset_id,
        $user_id,
        $game_slug,
        $complete,
        $source_operation
    )), static function (int $id): bool {
        return $id > 0;
    }));
}

function ll_tools_wordset_games_word_has_recording_type(array $word, string $recording_type): bool {
    $target = ll_tools_normalize_practice_recording_type_slug($recording_type);
    if ($target === '') {
        return false;
    }

    $practice_types = ll_tools_decode_practice_recording_types($word['practice_recording_types'] ?? []);
    if (in_array($target, $practice_types, true)) {
        return true;
    }

    $audio_files = isset($word['audio_files']) && is_array($word['audio_files']) ? $word['audio_files'] : [];
    foreach ($audio_files as $audio_file) {
        if (!is_array($audio_file)) {
            continue;
        }
        $entry_type = ll_tools_normalize_practice_recording_type_slug($audio_file['recording_type'] ?? '');
        $url = trim((string) ($audio_file['url'] ?? ''));
        if ($entry_type === $target && $url !== '') {
            return true;
        }
    }

    return false;
}

/**
 * Wordset games render card art into a canvas, so animated WebPs degrade to a still frame.
 */
function ll_tools_wordset_games_word_has_supported_image(array $word): bool {
    $image_url = trim((string) ($word['image'] ?? ''));
    if ($image_url === '') {
        return false;
    }

    $is_animated_webp = !empty($word['image_is_animated_webp']);
    $allow_animated_webp = (bool) apply_filters('ll_tools_wordset_games_allow_animated_webp_images', false, $word);

    return !$is_animated_webp || $allow_animated_webp;
}

/** A caption supplies information that picture-only games cannot show. */
function ll_tools_wordset_games_category_has_caption($category, int $wordset_id, ?bool &$complete = null): bool {
    $term = ll_tools_resolve_word_category_term($category, $complete);
    if (!$term instanceof WP_Term) {
        return false;
    }
    $owner = ll_tools_get_category_wordset_owner_id($term, $complete);
    if (!$complete || ($owner > 0 && $owner !== $wordset_id)) {
        return false;
    }

    // Captioned presentation is always explicit. Reading the stored settings also
    // avoids resolving legacy defaults by counting quiz media for whole lessons.
    $options = ll_tools_get_category_meta_with_source_fallback($term, 'll_quiz_option_type', true, $option_complete);
    $prompt = ll_tools_get_category_meta_with_source_fallback($term, 'll_quiz_prompt_type', true, $prompt_complete);
    $complete = $option_complete && $prompt_complete;
    $option_type = ll_tools_normalize_quiz_option_type($options);
    $prompt_type = ll_tools_normalize_quiz_prompt_type($prompt);
    return $option_type === 'image_text_translation'
        || in_array($prompt_type, ['image_text_translation', 'image_text_title'], true);
}

/** Check all lesson memberships so a second, picture-only assignment cannot bypass captions. */
function ll_tools_wordset_games_bubble_captioned_words(array $word_ids, int $wordset_id, ?bool &$complete = null): array {
    $memberships = ll_tools_get_object_term_ids_map($word_ids, 'word-category', $complete);
    if (!$complete) {
        return [];
    }

    return ll_tools_wordset_games_captioned_words_from_memberships($memberships, $wordset_id, $complete);
}

/** Reuse the current batch's lesson memberships before choosing a single lesson per word. */
function ll_tools_wordset_games_captioned_words_from_memberships(array $memberships, int $wordset_id, ?bool &$complete = null): array {
    $complete = true;
    $captioned_categories = [];
    $captioned_words = [];
    foreach ($memberships as $word_id => $category_ids) {
        foreach ($category_ids as $category_id) {
            if (!isset($captioned_categories[$category_id])) {
                $captioned_categories[$category_id] = ll_tools_wordset_games_category_has_caption($category_id, $wordset_id, $complete);
                if (!$complete) {
                    return [];
                }
            }
            if ($captioned_categories[$category_id]) {
                $captioned_words[$word_id] = true;
                break;
            }
        }
    }
    return $captioned_words;
}

function ll_tools_wordset_games_supported_image_word_lookup(array $word_ids, array $has_image_by_word): array {
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $lookup = [];
    foreach ($word_ids as $word_id) {
        if (!empty($has_image_by_word[$word_id])) {
            $lookup[$word_id] = true;
        }
    }
    if (empty($lookup) || !function_exists('ll_tools_get_effective_word_image_attachment_id_for_word') || !function_exists('ll_tools_is_attachment_animated_webp')) {
        return $lookup;
    }

    foreach (array_keys($lookup) as $word_id) {
        $attachment_id = (int) ll_tools_get_effective_word_image_attachment_id_for_word((int) $word_id, true);
        if ($attachment_id <= 0 || !ll_tools_is_attachment_animated_webp($attachment_id)) {
            continue;
        }

        $allow_animated_webp = (bool) apply_filters('ll_tools_wordset_games_allow_animated_webp_images', false, [
            'id' => (int) $word_id,
            'image_is_animated_webp' => true,
        ]);
        if (!$allow_animated_webp) {
            unset($lookup[$word_id]);
        }
    }

    return $lookup;
}

function ll_tools_wordset_games_prompt_recording_types(): array {
    $types = function_exists('ll_tools_get_main_recording_types')
        ? ll_tools_get_main_recording_types()
        : ['isolation', 'question', 'introduction'];

    return function_exists('ll_tools_sort_practice_recording_types')
        ? ll_tools_sort_practice_recording_types($types)
        : array_values(array_unique(array_filter(array_map('sanitize_key', (array) $types))));
}

function ll_tools_wordset_games_get_word_prompt_recording_types(array $word): array {
    $allowed = array_flip(ll_tools_wordset_games_prompt_recording_types());
    if (empty($allowed)) {
        return [];
    }

    $available = [];
    $practice_types = ll_tools_decode_practice_recording_types($word['practice_recording_types'] ?? []);
    foreach ($practice_types as $type) {
        if (isset($allowed[$type]) && ll_tools_wordset_games_word_has_recording_type($word, $type)) {
            $available[$type] = $type;
        }
    }

    $audio_files = isset($word['audio_files']) && is_array($word['audio_files']) ? $word['audio_files'] : [];
    foreach ($audio_files as $audio_file) {
        if (!is_array($audio_file)) {
            continue;
        }
        $url = trim((string) ($audio_file['url'] ?? ''));
        $type = ll_tools_normalize_practice_recording_type_slug($audio_file['recording_type'] ?? '');
        if ($url === '' || $type === '' || !isset($allowed[$type])) {
            continue;
        }
        $available[$type] = $type;
    }

    $out = array_values($available);
    return function_exists('ll_tools_sort_practice_recording_types')
        ? ll_tools_sort_practice_recording_types($out)
        : $out;
}

function ll_tools_wordset_games_collect_visible_words(int $wordset_id, int $user_id = 0, string $game_slug = ''): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_categories = ll_tools_wordset_games_visible_categories($wordset_id, $uid, $game_slug);
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($visible_categories) || empty($visible_category_ids)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $wordset_ids = [$wordset_id];
    $words_by_id = [];

    foreach ($visible_categories as $category_row) {
        $category_id = is_array($category_row) ? (int) ($category_row['id'] ?? 0) : 0;
        if ($category_id <= 0) {
            continue;
        }
        $term = get_term($category_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($term)
            : ['prompt_type' => 'audio', 'option_type' => 'image'];
        $merged_config = array_merge((array) $config, [
            'prompt_type' => 'audio',
            'option_type' => 'image',
        ]);

        $words = ll_tools_child_profile_filter_quiz_rows(ll_get_words_by_category($term, 'image', $wordset_ids, $merged_config), $uid);
        foreach ((array) $words as $word) {
            if (!is_array($word)) {
                continue;
            }

            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id <= 0) {
                continue;
            }

            if (!isset($words_by_id[$word_id])) {
                $word['category_id'] = $category_id;
                $word['category_name'] = (string) $term->name;
                $word['category_ids'] = [$category_id];
                $word['category_names'] = [(string) $term->name];
                $words_by_id[$word_id] = $word;
                continue;
            }

            $existing_category_ids = isset($words_by_id[$word_id]['category_ids']) && is_array($words_by_id[$word_id]['category_ids'])
                ? $words_by_id[$word_id]['category_ids']
                : [];
            $existing_category_names = isset($words_by_id[$word_id]['category_names']) && is_array($words_by_id[$word_id]['category_names'])
                ? $words_by_id[$word_id]['category_names']
                : [];

            if (!in_array($category_id, $existing_category_ids, true)) {
                $existing_category_ids[] = $category_id;
            }
            if (!in_array((string) $term->name, $existing_category_names, true)) {
                $existing_category_names[] = (string) $term->name;
            }

            $words_by_id[$word_id]['category_ids'] = array_values(array_unique(array_filter(array_map('intval', $existing_category_ids), static function (int $id): bool {
                return $id > 0;
            })));
            $words_by_id[$word_id]['category_names'] = array_values(array_unique(array_filter(array_map('strval', $existing_category_names), static function (string $name): bool {
                return $name !== '';
            })));
        }
    }

    return [
        'categories' => $visible_categories,
        'category_ids' => $visible_category_ids,
        'words' => array_values($words_by_id),
    ];
}

function ll_tools_wordset_games_collect_visible_speaking_words(int $wordset_id, int $user_id = 0, string $game_slug = ''): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    if ($wordset_id <= 0) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_categories = ll_tools_wordset_games_visible_categories($wordset_id, $uid, $game_slug);
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($visible_categories) || empty($visible_category_ids)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $wordset_ids = [$wordset_id];
    $words_by_id = [];
    foreach ($visible_categories as $category_row) {
        $category_id = is_array($category_row) ? (int) ($category_row['id'] ?? 0) : 0;
        if ($category_id <= 0) {
            continue;
        }
        $term = get_term($category_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($term)
            : ['prompt_type' => 'text_title', 'option_type' => 'text_title'];
        $merged_config = array_merge((array) $config, [
            'prompt_type' => 'text_title',
            'option_type' => 'text_title',
        ]);

        $words = ll_tools_child_profile_filter_quiz_rows(ll_get_words_by_category($term, 'text_title', $wordset_ids, $merged_config), $uid);
        foreach ((array) $words as $word) {
            if (!is_array($word)) {
                continue;
            }

            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id <= 0) {
                continue;
            }

            if (!isset($words_by_id[$word_id])) {
                $word['category_id'] = $category_id;
                $word['category_name'] = (string) $term->name;
                $word['category_ids'] = [$category_id];
                $word['category_names'] = [(string) $term->name];
                $words_by_id[$word_id] = $word;
                continue;
            }

            $existing_category_ids = isset($words_by_id[$word_id]['category_ids']) && is_array($words_by_id[$word_id]['category_ids'])
                ? $words_by_id[$word_id]['category_ids']
                : [];
            $existing_category_names = isset($words_by_id[$word_id]['category_names']) && is_array($words_by_id[$word_id]['category_names'])
                ? $words_by_id[$word_id]['category_names']
                : [];

            if (!in_array($category_id, $existing_category_ids, true)) {
                $existing_category_ids[] = $category_id;
            }
            if (!in_array((string) $term->name, $existing_category_names, true)) {
                $existing_category_names[] = (string) $term->name;
            }

            $words_by_id[$word_id]['category_ids'] = array_values(array_unique(array_filter(array_map('intval', $existing_category_ids), static function (int $id): bool {
                return $id > 0;
            })));
            $words_by_id[$word_id]['category_names'] = array_values(array_unique(array_filter(array_map('strval', $existing_category_names), static function (string $name): bool {
                return $name !== '';
            })));
        }
    }

    return [
        'categories' => $visible_categories,
        'category_ids' => $visible_category_ids,
        'words' => array_values($words_by_id),
    ];
}

function ll_tools_wordset_games_parse_lineup_word_order_meta($raw_value, int $unique_limit = 0, ?bool &$truncated = null): array {
    $unique_limit = max(0, $unique_limit);
    $truncated = false;
    $inspection_limit = $unique_limit > 0
        ? min(4000, $unique_limit > 1000 ? 4000 : max(1, $unique_limit * 4))
        : 0;

    // Learner requests pass a hard limit. Parse string fallbacks incrementally
    // so a legacy oversized value does not first expand into an unbounded array.
    // Bound bytes and inspected tokens separately because invalid or duplicate
    // prefixes never advance the unique-ID limit.
    if (is_string($raw_value) && $unique_limit > 0) {
        $seen = [];
        $ordered_ids = [];
        $token = '';
        $token_overflow = false;
        $inspected_tokens = 0;
        $raw_length = strlen($raw_value);
        $byte_limit = max(4096, min(128 * 1024, $inspection_limit * 64));
        $scan_length = min($raw_length, $byte_limit);
        for ($offset = 0; $offset < $scan_length; $offset++) {
            $character = $raw_value[$offset];
            $is_delimiter = $character === ','
                || $character === '['
                || $character === ']'
                || $character === '{'
                || $character === '}'
                || $character === ':'
                || $character === '"'
                || $character === "'"
                || ctype_space($character);
            if (!$is_delimiter) {
                if (strlen($token) < 32) {
                    $token .= $character;
                } else {
                    $token_overflow = true;
                }
                continue;
            }

            if ($token !== '') {
                $inspected_tokens++;
                if (!$token_overflow) {
                    $word_id = (int) $token;
                    if ($word_id > 0 && !isset($seen[$word_id])) {
                        $seen[$word_id] = true;
                        $ordered_ids[] = $word_id;
                    }
                }
            }
            $token = '';
            $token_overflow = false;

            if (count($ordered_ids) >= $unique_limit || $inspected_tokens >= $inspection_limit) {
                // Conservatively treat any remaining bytes as an unscanned
                // suffix rather than walking an arbitrarily large string.
                $truncated = $offset < ($raw_length - 1);
                return $ordered_ids;
            }
        }

        if ($scan_length < $raw_length) {
            $truncated = true;
            return $ordered_ids;
        }

        if ($token !== '') {
            $inspected_tokens++;
            if (!$token_overflow) {
                $word_id = (int) $token;
                if ($word_id > 0 && !isset($seen[$word_id])) {
                    $ordered_ids[] = $word_id;
                }
            }
        }

        return $ordered_ids;
    }

    if (is_string($raw_value)) {
        $trimmed = trim($raw_value);
        if ($trimmed === '') {
            return [];
        }

        if ($trimmed[0] === '[' || $trimmed[0] === '{') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $raw_value = $decoded;
            } else {
                $raw_value = preg_split('/[\s,]+/', $trimmed);
            }
        } else {
            $raw_value = preg_split('/[\s,]+/', $trimmed);
        }
    }

    if (!is_array($raw_value)) {
        return [];
    }

    $seen = [];
    $ordered_ids = [];
    $raw_count = count($raw_value);
    $processed_count = 0;
    foreach ($raw_value as $raw_word_id) {
        if ($inspection_limit > 0 && $processed_count >= $inspection_limit) {
            $truncated = true;
            break;
        }
        $processed_count++;
        $word_id = (int) $raw_word_id;
        if ($word_id <= 0 || isset($seen[$word_id])) {
            continue;
        }
        $seen[$word_id] = true;
        $ordered_ids[] = $word_id;
        if ($unique_limit > 0 && count($ordered_ids) >= $unique_limit) {
            $truncated = $processed_count < $raw_count;
            break;
        }
    }

    return $ordered_ids;
}

/**
 * Resolve only the bounded Line Up prefix needed by a learner request.
 *
 * The taxonomy manager deliberately expands the complete category so an
 * administrator can edit every row. Learner catalog and launch requests must
 * not reuse that unbounded representation merely to decide availability or
 * build a capped sequence.
 */
function ll_tools_wordset_games_get_category_lineup_runtime_config(int $category_id, int $word_limit = 0, ?array $eligible_ids = null): array {
    global $wpdb;

    $empty = [
        'direction' => 'auto',
        'word_ids' => [],
        'configured_word_count' => 0,
        'configured_word_count_lower_bound' => 0,
        'configured_word_count_is_exact' => true,
        'sequence_truncated' => false,
        'saved_order_scan_truncated' => false,
        'source_complete' => true,
        'retryable' => false,
        'reason_code' => '',
    ];
    $category_id = max(0, $category_id);
    if ($category_id <= 0 || $eligible_ids === []) {
        return $empty;
    }

    $minimum_length = ll_tools_wordset_games_lineup_min_sequence_length();
    $word_limit = $word_limit > 0 ? $word_limit : ll_tools_wordset_games_lineup_launch_word_cap();
    $word_limit = max($minimum_length, min(60, $word_limit));
    $wpdb->last_error = '';
    $term = get_term($category_id, 'word-category');
    $term_source_complete = (string) $wpdb->last_error === '';
    $wpdb->last_error = '';
    if (!$term_source_complete) {
        return array_merge($empty, [
            'configured_word_count_is_exact' => false,
            'source_complete' => false,
            'retryable' => true,
            'reason_code' => 'source_incomplete',
            'source_operation' => 'category_term_read',
        ]);
    }
    if (!($term instanceof WP_Term) || is_wp_error($term)) {
        return $empty;
    }

    $order_key = defined('LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY')
        ? LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY
        : 'll_category_lineup_word_order';
    $direction_key = defined('LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY')
        ? LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY
        : 'll_category_lineup_direction';
    $order_source_complete = true;
    $direction_source_complete = true;
    if (function_exists('ll_tools_get_category_meta_with_source_fallback')) {
        $raw_order = ll_tools_get_category_meta_with_source_fallback(
            $term,
            $order_key,
            false,
            $order_source_complete
        );
        $raw_direction = ll_tools_get_category_meta_with_source_fallback(
            $term,
            $direction_key,
            false,
            $direction_source_complete
        );
    } else {
        $wpdb->last_error = '';
        $raw_order = get_term_meta($category_id, $order_key, true);
        $order_source_complete = (string) $wpdb->last_error === '';

        $wpdb->last_error = '';
        $raw_direction = get_term_meta($category_id, $direction_key, true);
        $direction_source_complete = (string) $wpdb->last_error === '';
    }
    $wpdb->last_error = '';

    if (!$order_source_complete || !$direction_source_complete) {
        return array_merge($empty, [
            'configured_word_count_is_exact' => false,
            'source_complete' => false,
            'retryable' => true,
            'reason_code' => 'source_incomplete',
            'source_operation' => !$order_source_complete
                ? 'saved_order_meta_read'
                : 'direction_meta_read',
        ]);
    }

    $scan_cap = (int) apply_filters(
        'll_tools_wordset_games_lineup_saved_scan_cap',
        max(240, $word_limit * 4, $eligible_ids !== null ? ll_tools_category_lineup_replace_limit() : 0),
        $category_id,
        $word_limit
    );
    $scan_cap = max($word_limit, min(1000, $scan_cap));
    $saved_order_scan_truncated = false;
    $saved_ids = ll_tools_wordset_games_parse_lineup_word_order_meta(
        $raw_order,
        $scan_cap,
        $saved_order_scan_truncated
    );
    if ($eligible_ids !== null) {
        $saved_ids = array_values(array_intersect($saved_ids, $eligible_ids));
    }

    // Only hash the bounded representation that can affect this request.
    $signature = md5((string) wp_json_encode([
        'limit' => $word_limit,
        'count' => (int) $term->count,
        'saved_ids' => $saved_ids,
        'eligible_ids' => $eligible_ids,
        'saved_order_scan_truncated' => $saved_order_scan_truncated,
        'direction' => $raw_direction,
    ]));
    static $cache = [];
    if (isset($cache[$category_id][$signature])) {
        return $cache[$category_id][$signature];
    }

    $scan_batch_size = max($word_limit, 60);
    $ordered_ids = [];
    $ordered_lookup = [];
    $has_more = false;

    foreach (array_chunk($saved_ids, $scan_batch_size) as $saved_chunk) {
        $wpdb->last_error = '';
        $valid_ids = get_posts([
            'post_type' => 'words',
            'post_status' => 'publish',
            'posts_per_page' => count($saved_chunk),
            'fields' => 'ids',
            'orderby' => 'post__in',
            'post__in' => $saved_chunk,
            'no_found_rows' => true,
            'cache_results' => false,
            'tax_query' => [
                [
                    'taxonomy' => 'word-category',
                    'field' => 'term_id',
                    'terms' => [$category_id],
                    'include_children' => false,
                ],
            ],
        ]);
        $query_failed = is_wp_error($valid_ids) || (string) $wpdb->last_error !== '';
        $wpdb->last_error = '';
        if ($query_failed) {
            return array_merge($empty, [
                'configured_word_count_is_exact' => false,
                'saved_order_scan_truncated' => $saved_order_scan_truncated,
                'source_complete' => false,
                'retryable' => true,
                'reason_code' => 'source_incomplete',
                'source_operation' => 'saved_order_validation',
            ]);
        }
        $valid_lookup = array_fill_keys(array_map('intval', (array) $valid_ids), true);

        foreach ($saved_chunk as $saved_id) {
            $saved_id = (int) $saved_id;
            if ($saved_id <= 0 || empty($valid_lookup[$saved_id]) || isset($ordered_lookup[$saved_id])) {
                continue;
            }
            if (count($ordered_ids) >= $word_limit) {
                $has_more = true;
                break;
            }
            $ordered_lookup[$saved_id] = true;
            $ordered_ids[] = $saved_id;
        }
        if (count($ordered_ids) >= $word_limit) {
            break;
        }
    }

    if (count($ordered_ids) < $word_limit || !$has_more) {
        $remaining = max(0, $word_limit - count($ordered_ids));
        $wpdb->last_error = '';
        $default_query = new WP_Query([
            'post_type' => 'words',
            'post_status' => 'publish',
            'posts_per_page' => max(1, $remaining + 1),
            'fields' => 'ids',
            'orderby' => 'title',
            'order' => 'ASC',
            'no_found_rows' => true,
            'cache_results' => false,
            'tax_query' => [
                [
                    'taxonomy' => 'word-category',
                    'field' => 'term_id',
                    'terms' => [$category_id],
                    'include_children' => false,
                ],
            ],
        ] + ($eligible_ids === null
            ? ['post__not_in' => $ordered_ids]
            : ['post__in' => array_values(array_diff($eligible_ids, $ordered_ids)) ?: [0]]));
        $query_failed = (string) $wpdb->last_error !== '';
        $wpdb->last_error = '';
        if ($query_failed) {
            return array_merge($empty, [
                'configured_word_count_is_exact' => false,
                'saved_order_scan_truncated' => $saved_order_scan_truncated,
                'source_complete' => false,
                'retryable' => true,
                'reason_code' => 'source_incomplete',
                'source_operation' => 'default_order_query',
            ]);
        }
        foreach (array_map('intval', (array) $default_query->posts) as $default_id) {
            if ($default_id <= 0 || isset($ordered_lookup[$default_id])) {
                continue;
            }
            if (count($ordered_ids) >= $word_limit) {
                $has_more = true;
                break;
            }
            $ordered_lookup[$default_id] = true;
            $ordered_ids[] = $default_id;
        }
    }

    $direction = sanitize_key((string) $raw_direction);
    if (!in_array($direction, ['auto', 'ltr', 'rtl'], true)) {
        $direction = 'auto';
    }
    $configured_word_count = count($ordered_ids) + ($has_more ? 1 : 0);
    $config = [
        'direction' => $direction,
        'word_ids' => array_values($ordered_ids),
        // Retain the historical field while stating whether its bounded value
        // is exact. When truncated it is explicitly a lower bound.
        'configured_word_count' => $configured_word_count,
        'configured_word_count_lower_bound' => $configured_word_count,
        'configured_word_count_is_exact' => !$has_more,
        'sequence_truncated' => $has_more,
        'saved_order_scan_truncated' => $saved_order_scan_truncated,
        'source_complete' => true,
        'retryable' => false,
        'reason_code' => '',
    ];
    $cache[$category_id][$signature] = $config;

    return $config;
}

function ll_tools_wordset_games_get_category_lineup_word_order(int $category_id): array {
    $category_id = max(0, $category_id);
    if ($category_id <= 0) {
        return [];
    }

    if (function_exists('ll_tools_get_category_lineup_config')) {
        $config = ll_tools_get_category_lineup_config($category_id);
        $ordered_ids = is_array($config) ? ($config['word_ids'] ?? []) : [];
        return array_values(array_filter(array_map('intval', (array) $ordered_ids), static function (int $word_id): bool {
            return $word_id > 0;
        }));
    }

    if (function_exists('ll_tools_get_category_lineup_word_order')) {
        $ordered_ids = ll_tools_get_category_lineup_word_order($category_id);
        return array_values(array_filter(array_map('intval', (array) $ordered_ids), static function (int $word_id): bool {
            return $word_id > 0;
        }));
    }

    return ll_tools_wordset_games_parse_lineup_word_order_meta(
        get_term_meta(
            $category_id,
            defined('LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY')
                ? LL_TOOLS_CATEGORY_LINEUP_WORD_ORDER_META_KEY
                : 'll_category_lineup_word_order',
            true
        )
    );
}

function ll_tools_wordset_games_get_category_lineup_direction(int $category_id): string {
    $category_id = max(0, $category_id);
    if ($category_id <= 0) {
        return 'auto';
    }

    $direction_key = defined('LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY')
        ? LL_TOOLS_CATEGORY_LINEUP_DIRECTION_META_KEY
        : 'll_category_lineup_direction';
    $term = get_term($category_id, 'word-category');
    $direction = ($term instanceof WP_Term && function_exists('ll_tools_get_category_meta_with_source_fallback'))
        ? (string) ll_tools_get_category_meta_with_source_fallback($term, $direction_key)
        : (string) get_term_meta($category_id, $direction_key, true);

    $direction = sanitize_key($direction);
    return in_array($direction, ['auto', 'ltr', 'rtl'], true) ? $direction : 'auto';
}

function ll_tools_wordset_games_lineup_default_direction_for_wordset(int $wordset_id): string {
    $language = function_exists('ll_tools_get_wordset_target_language')
        ? (string) ll_tools_get_wordset_target_language([$wordset_id])
        : '';
    if (function_exists('ll_tools_wordset_games_normalize_text_language_code')) {
        $language = ll_tools_wordset_games_normalize_text_language_code($language);
    } else {
        $language = strtolower((string) preg_replace('/[^a-z_-]/', '', $language));
    }
    if (!is_string($language) || $language === '') {
        return 'ltr';
    }

    $language = str_replace('_', '-', $language);
    $base_code = preg_replace('/-.*/', '', $language);
    $rtl_codes = (array) apply_filters('ll_tools_wordset_games_lineup_rtl_language_codes', [
        'ar',
        'arc',
        'dv',
        'fa',
        'ha',
        'he',
        'khw',
        'ks',
        'ku',
        'ps',
        'sd',
        'ug',
        'ur',
        'yi',
    ]);
    $rtl_codes = array_values(array_filter(array_map(static function ($code): string {
        return strtolower(trim((string) $code));
    }, $rtl_codes), static function (string $code): bool {
        return $code !== '';
    }));

    return in_array($base_code, $rtl_codes, true) ? 'rtl' : 'ltr';
}

function ll_tools_wordset_games_resolve_lineup_direction(string $stored_direction, int $wordset_id): string {
    $stored_direction = sanitize_key($stored_direction);
    if ($stored_direction === 'ltr' || $stored_direction === 'rtl') {
        return $stored_direction;
    }

    return ll_tools_wordset_games_lineup_default_direction_for_wordset($wordset_id);
}

function ll_tools_wordset_games_split_graphemes(string $text): array {
    $text = (string) $text;
    if ($text === '') {
        return [];
    }

    if (preg_match_all('/\X/u', $text, $matches) && !empty($matches[0])) {
        return array_values($matches[0]);
    }

    $units = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    if (is_array($units) && !empty($units)) {
        return array_values($units);
    }

    return str_split($text);
}

function ll_tools_wordset_games_unscramble_unit_is_movable(string $unit): bool {
    return $unit !== '' && preg_match('/[\p{L}\p{N}]/u', $unit) === 1;
}

function ll_tools_wordset_games_build_unscramble_units(string $text): array {
    $units = [];
    foreach (ll_tools_wordset_games_split_graphemes($text) as $index => $unit) {
        $units[] = [
            'id' => (int) $index + 1,
            'text' => (string) $unit,
            'movable' => ll_tools_wordset_games_unscramble_unit_is_movable((string) $unit),
            'target_position' => (int) $index,
        ];
    }

    return $units;
}

function ll_tools_wordset_games_count_unscramble_movable_units(array $units): int {
    return count(array_filter($units, static function ($unit): bool {
        return is_array($unit) && !empty($unit['movable']);
    }));
}

function ll_tools_wordset_games_unscramble_normalize_compare_text(string $text): string {
    $text = trim((string) preg_replace('/[\p{P}\p{S}]+/u', '', $text));
    $text = trim((string) preg_replace('/\s+/u', '', $text));
    if ($text === '') {
        return '';
    }

    if (function_exists('mb_strtolower')) {
        return mb_strtolower($text, 'UTF-8');
    }

    return strtolower($text);
}

function ll_tools_wordset_games_prepare_unscramble_answer_text(string $text): string {
    $text = trim((string) preg_replace('/[\p{P}\p{S}]+/u', '', $text));
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    return trim($text);
}

function ll_tools_wordset_games_resolve_unscramble_display_texts(array $word): array {
    $word_id = (int) ($word['id'] ?? 0);
    $wordset_ids = isset($word['wordset_ids']) && is_array($word['wordset_ids'])
        ? array_values(array_filter(array_map('intval', $word['wordset_ids']), static function (int $id): bool {
            return $id > 0;
        }))
        : [];
    if (empty($wordset_ids) && $word_id > 0 && function_exists('ll_tools_get_post_wordset_ids')) {
        $wordset_ids = array_values(array_filter(array_map('intval', (array) ll_tools_get_post_wordset_ids($word_id)), static function (int $id): bool {
            return $id > 0;
        }));
    }

    $display_texts = ($word_id > 0 && function_exists('ll_tools_get_word_text_parts'))
        ? ll_tools_get_word_text_parts($word_id, null, true, $wordset_ids)
        : [];
    $answer_text = trim((string) ($display_texts['word_text'] ?? ''));
    $translation_text = trim((string) ($display_texts['translation_text'] ?? ''));

    $answer_text = ll_tools_wordset_games_prepare_unscramble_answer_text($answer_text);
    $translation_text = trim($translation_text);

    if ($answer_text !== '' && function_exists('ll_tools_protect_maqqef_for_display')) {
        $answer_text = ll_tools_protect_maqqef_for_display($answer_text);
    }
    if ($translation_text !== '' && function_exists('ll_tools_protect_maqqef_for_display')) {
        $translation_text = ll_tools_protect_maqqef_for_display($translation_text);
    }

    return [
        'answer_text' => trim($answer_text),
        'translation_text' => trim($translation_text),
    ];
}

function ll_tools_wordset_games_resolve_unscramble_answer_text(array $word): string {
    $texts = ll_tools_wordset_games_resolve_unscramble_display_texts($word);
    return trim((string) ($texts['answer_text'] ?? ''));
}

function ll_tools_wordset_games_resolve_unscramble_prompt(array $word, string $answer_text = '', ?array $display_texts = null): array {
    $image = trim((string) ($word['image'] ?? ''));
    if ($image !== '') {
        return [
            'type' => 'image',
            'text' => '',
            'image' => $image,
        ];
    }

    $answer = $answer_text !== ''
        ? $answer_text
        : ll_tools_wordset_games_resolve_unscramble_answer_text($word);
    $normalized_answer = ll_tools_wordset_games_unscramble_normalize_compare_text($answer);
    $display_texts ??= ll_tools_wordset_games_resolve_unscramble_display_texts($word);
    $candidates = [
        trim((string) ($display_texts['translation_text'] ?? '')),
        trim((string) ($word['translation'] ?? '')),
        trim((string) ($word['prompt_label'] ?? '')),
        trim((string) ($word['recording_translation'] ?? '')),
    ];

    foreach ($candidates as $candidate) {
        if ($candidate === '') {
            continue;
        }

        if (ll_tools_wordset_games_unscramble_normalize_compare_text($candidate) === $normalized_answer) {
            continue;
        }

        return [
            'type' => 'text',
            'text' => $candidate,
            'image' => '',
        ];
    }

    return [
        'type' => '',
        'text' => '',
        'image' => '',
    ];
}

function ll_tools_wordset_games_build_unscramble_word_entry(array $word, int $wordset_id, bool $eligibility_only = false): ?array {
    $word_id = (int) ($word['id'] ?? 0);
    $display_texts = ll_tools_wordset_games_resolve_unscramble_display_texts($word);
    $answer_text = $display_texts['answer_text'];
    if ($answer_text === '') {
        return null;
    }

    $units = ll_tools_wordset_games_build_unscramble_units($answer_text);
    $unit_count = count($units);
    $movable_unit_count = ll_tools_wordset_games_count_unscramble_movable_units($units);
    $minimum_tile_count = ll_tools_wordset_games_unscramble_min_tile_count();
    $maximum_tile_count = ll_tools_wordset_games_unscramble_max_tile_count();
    $maximum_unit_count = ll_tools_wordset_games_unscramble_max_unit_count();
    if (
        $movable_unit_count < $minimum_tile_count
        || $movable_unit_count > $maximum_tile_count
        || $unit_count > $maximum_unit_count
    ) {
        return null;
    }

    $prompt = ll_tools_wordset_games_resolve_unscramble_prompt($word, $answer_text, $display_texts);
    if ($eligibility_only) {
        // Text eligibility projections omit images. Resolve one only when it is the sole possible clue.
        if ($prompt['type'] === '') {
            $image = ll_tools_get_effective_word_image_data_for_word($word_id, 'full', false);
            if (empty($image['url'])) {
                return null;
            }
        }
        return $word;
    }
    if ($prompt['type'] === '') {
        return null;
    }

    $word['unscramble_answer_text'] = $answer_text;
    $word['unscramble_units'] = $units;
    $word['unscramble_unit_count'] = $unit_count;
    $word['unscramble_movable_unit_count'] = $movable_unit_count;
    $word['unscramble_prompt_type'] = (string) ($prompt['type'] ?? '');
    $word['unscramble_prompt_text'] = (string) ($prompt['text'] ?? '');
    $word['unscramble_prompt_image'] = (string) ($prompt['image'] ?? '');
    $word['unscramble_direction'] = ll_tools_wordset_games_lineup_default_direction_for_wordset($wordset_id);
    $word['speaking_best_correct_audio_url'] = trim((string) ($word['speaking_best_correct_audio_url'] ?? ''));
    if ($word['speaking_best_correct_audio_url'] === '' && $word_id > 0) {
        $word['speaking_best_correct_audio_url'] = trim((string) ll_tools_wordset_games_get_best_correct_audio_url($word_id, $word));
    }

    return $word;
}

function ll_tools_wordset_games_unscramble_candidate_word_cap(int $launch_word_cap): int {
    $minimum = ll_tools_wordset_games_min_word_count();
    $default = max($minimum, $launch_word_cap * 3);
    return max(
        $minimum,
        min(500, (int) apply_filters('ll_tools_wordset_games_unscramble_candidate_word_cap', $default, $launch_word_cap))
    );
}

function ll_tools_wordset_games_scoped_candidate_rows(
    array $word_ids,
    int $user_id,
    array $visible_category_ids,
    ?bool &$complete = null,
    array $priorities = []
): array {
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    $word_ids = ll_tools_child_profile_filter_word_ids($word_ids, $user_id, $complete);
    $visible_category_ids = array_values(array_filter(array_map('intval', $visible_category_ids), static function (int $category_id): bool {
        return $category_id > 0;
    }));
    if (empty($word_ids) || empty($visible_category_ids)) {
        return [];
    }

    $visible_category_lookup = array_fill_keys($visible_category_ids, true);
    $category_data_complete = false;
    $category_ids_by_word = function_exists('ll_tools_get_object_term_ids_map')
        ? ll_tools_get_object_term_ids_map($word_ids, 'word-category', $category_data_complete)
        : [];
    $progress_data_complete = true;
    $rows = [];
    foreach ($word_ids as $word_id) {
        $word_category_ids = isset($category_ids_by_word[$word_id]) && is_array($category_ids_by_word[$word_id])
            ? array_values(array_filter(array_map('intval', $category_ids_by_word[$word_id]), static function (int $category_id) use ($visible_category_lookup): bool {
                return $category_id > 0 && !empty($visible_category_lookup[$category_id]);
            }))
            : [];
        if (empty($word_category_ids)) {
            continue;
        }

        $rows[$word_id] = [
            'id' => $word_id,
            'category_id' => (int) reset($word_category_ids),
            'category_ids' => $word_category_ids,
        ];
    }

    $progress = $user_id > 0 && $rows
        ? ll_tools_get_user_word_progress_rows($user_id, array_keys($rows), $progress_data_complete)
        : [];
    $complete = $complete && $category_data_complete && $progress_data_complete;
    $ranks = ll_tools_wordset_games_rank_batch($priorities, $progress, array_column($rows, 'category_ids', 'id'));
    foreach ($rows as $id => $row) {
        if ($priorities) { $rows[$id]['game_priority'] = $ranks[$id] ?? 0; }
        $rows[$id]['progress_status'] = ll_tools_user_progress_word_status($progress[$id] ?? []);
    }
    return array_values($rows);
}

function ll_tools_wordset_games_prepare_unscramble_candidates(
    int $wordset_id,
    int $user_id,
    array $candidate_rows,
    ?array $visible_categories = null,
    bool $eligibility_only = false
): array {
    if (empty($candidate_rows)) {
        return [];
    }

    $collected = ll_tools_wordset_games_collect_visible_speaking_words_for_candidate_pool(
        $wordset_id,
        $user_id,
        'unscramble',
        $candidate_rows,
        $visible_categories,
        $eligibility_only
    );
    $prepared = [];
    $projected_wordsets = $eligibility_only
        ? ll_tools_get_object_term_ids_map(array_column($collected['words'], 'id'), 'wordset')
        : [];
    foreach ((array) ($collected['words'] ?? []) as $word) {
        if (!is_array($word)) {
            continue;
        }
        if ($eligibility_only) {
            $word['wordset_ids'] = $projected_wordsets[$word['id']] ?? [$wordset_id];
        }
        $entry = ll_tools_wordset_games_build_unscramble_word_entry($word, $wordset_id, $eligibility_only);
        if (is_array($entry)) {
            $prepared[] = $entry;
        }
    }

    return $prepared;
}

function ll_tools_wordset_games_build_unscramble_pool(int $wordset_id, int $user_id = 0, ?array $offline_category_ids = null): array {
    return ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $user_id, 'unscramble', $offline_category_ids);
}

/** Select the player's words before limiting the sequence, then recover its authored order. */
function ll_tools_wordset_games_learner_lineup_config(
    int $wordset_id, int $user_id, int $category_id, int $limit, array $scope, ?array $member_ids = null, ?array $progress = null
): array {
    global $wpdb;
    if (empty($scope['has_progress'])) {
        $eligible = $category_id === (int) $scope['starter_category_id'] ? $member_ids : [];
        return ll_tools_wordset_games_get_category_lineup_runtime_config($category_id, $limit, $eligible);
    }

    $tiers = [];
    $scores = [];
    for ($offset = 0; ; $offset += 250) {
        $wpdb->last_error = '';
        $ids = $member_ids === null
            ? ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, $category_id, 250, $offset)
            : array_slice($member_ids, $offset, 250);
        if ($wpdb->last_error !== '') {
            return ['source_complete' => false, 'source_operation' => 'lineup_membership'];
        }
        $rows = $progress;
        if ($rows === null) {
            $rows = ll_tools_get_user_word_progress_summary_rows($user_id, $ids, $complete);
            if (!$complete) {
                return ['source_complete' => false, 'source_operation' => 'lineup_progress'];
            }
        }
        $ranks = ll_tools_wordset_games_rank_batch($scope['priorities'] ?? [], $rows, array_fill_keys($ids, [$category_id]));
        foreach ($ids as $id) {
            $status = ll_tools_user_progress_word_status($rows[$id] ?? []);
            if ($status === 'new') { continue; }
            $scores[$id] = $ranks[$id] ?? 0;
            $tiers[2 * $scores[$id] + (int) ($status === 'studied')][] = $id;
        }
        if (count($ids) < 250) {
            break;
        }
    }
    $total = count($scores);
    krsort($tiers, SORT_NUMERIC);
    $selected = [];
    foreach ($tiers as $tier) {
        $slots = $limit - count($selected);
        if ($slots <= 0) { break; }
        // A single tier can be limited during the final authored-order read.
        if ($selected && count($tier) > $slots) {
            $ordered = ll_tools_wordset_games_get_category_lineup_runtime_config($category_id, $limit, $tier);
            if (empty($ordered['source_complete'])) { return $ordered; }
            $tier = array_slice($ordered['word_ids'], 0, $slots);
        }
        array_push($selected, ...$tier);
    }
    $config = ll_tools_wordset_games_get_category_lineup_runtime_config($category_id, $limit, $selected);
    $config['priority_score'] = array_sum(array_intersect_key($scores, array_flip($config['word_ids'] ?? [])));
    if (!empty($config['source_complete']) && $total > $limit) {
        $config['sequence_truncated'] = true;
        $config['configured_word_count'] = $config['configured_word_count_lower_bound'] = $limit + 1;
        $config['configured_word_count_is_exact'] = false;
    }
    return $config;
}

function ll_tools_wordset_games_build_lineup_sequence(
    int $wordset_id,
    WP_Term $category_term,
    int $word_cap = 0,
    ?bool &$complete = null,
    ?string &$source_operation = null,
    ?array $runtime_config = null
): ?array {
    $complete = true;
    $source_operation = '';
    $minimum_length = ll_tools_wordset_games_lineup_min_sequence_length();
    $word_cap = $word_cap > 0 ? max($minimum_length, min(60, $word_cap)) : ll_tools_wordset_games_lineup_launch_word_cap();
    $runtime_config = $runtime_config ?? ll_tools_wordset_games_get_category_lineup_runtime_config((int) $category_term->term_id, $word_cap);
    if (array_key_exists('source_complete', $runtime_config) && empty($runtime_config['source_complete'])) {
        $complete = false;
        $source_operation = sanitize_key((string) ($runtime_config['source_operation'] ?? 'lineup_runtime_config'));
        return null;
    }
    $ordered_word_ids = (array) ($runtime_config['word_ids'] ?? []);
    if (empty($ordered_word_ids)) {
        return null;
    }
    $configured_word_count = max(count($ordered_word_ids), (int) ($runtime_config['configured_word_count'] ?? 0));

    $config = [
        'prompt_type' => 'text_title',
        'option_type' => 'text_title',
        '__candidate_word_ids' => $ordered_word_ids,
    ];
    $words_complete = true;
    $words = ll_tools_child_profile_filter_quiz_rows(ll_get_words_by_category($category_term, 'text_title', [$wordset_id], $config, $words_complete));
    if (!$words_complete) {
        $complete = false;
        $source_operation = 'sequence_word_hydration';
        return null;
    }
    $category_label = function_exists('ll_tools_get_category_display_name')
        ? (string) ll_tools_get_category_display_name($category_term, ['wordset_ids' => [$wordset_id]])
        : (string) $category_term->name;
    $words_by_id = [];
    foreach ((array) $words as $word) {
        if (!is_array($word)) {
            continue;
        }

        $word_id = (int) ($word['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }

        $word['category_id'] = (int) $category_term->term_id;
        $word['category_name'] = $category_label;
        $word['category_ids'] = [(int) $category_term->term_id];
        $word['category_names'] = [$category_label];
        $words_by_id[$word_id] = $word;
    }

    if (empty($words_by_id)) {
        return null;
    }

    $ordered_words = [];
    foreach ($ordered_word_ids as $position => $word_id) {
        if (!isset($words_by_id[$word_id])) {
            continue;
        }

        $word = $words_by_id[$word_id];
        $word['lineup_position'] = (int) $position;
        $ordered_words[] = $word;
    }

    if (count($ordered_words) < $minimum_length) {
        return null;
    }

    return [
        'category_id' => (int) $category_term->term_id,
        'category_name' => $category_label,
        'category_slug' => (string) $category_term->slug,
        'direction' => ll_tools_wordset_games_resolve_lineup_direction((string) ($runtime_config['direction'] ?? 'auto'), $wordset_id),
        'game_priority' => $runtime_config['priority_score'] ?? 0,
        'word_count' => count($ordered_words),
        'configured_word_count' => $configured_word_count,
        'configured_word_count_lower_bound' => max(
            $configured_word_count,
            (int) ($runtime_config['configured_word_count_lower_bound'] ?? 0)
        ),
        'configured_word_count_is_exact' => !empty($runtime_config['configured_word_count_is_exact']),
        'sequence_truncated' => !empty($runtime_config['sequence_truncated']) || count($ordered_words) < $configured_word_count,
        'words' => array_values($ordered_words),
    ];
}

function ll_tools_wordset_games_build_lineup_pool(int $wordset_id, int $user_id = 0, ?array $offline_category_ids = null): array {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $uid = $offline_category_ids === null ? (int) ($user_id ?: get_current_user_id()) : 0;
    $source_complete = true;
    $source_operation = '';
    $visible_categories = ll_tools_wordset_games_visible_categories(
        $wordset_id,
        $uid,
        'line-up',
        $source_complete,
        $source_operation,
        $offline_category_ids
    );
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    $minimum_sequence_length = ll_tools_wordset_games_lineup_min_sequence_length();
    $sequence_cap = ll_tools_wordset_games_lineup_launch_sequence_cap();
    $sequence_word_cap = ll_tools_wordset_games_lineup_launch_word_cap();
    $scope = $offline_category_ids === null ? ll_tools_wordset_games_progress_scope($wordset_id, $uid) : null;
    if (!empty($scope['has_progress'])) {
        $scope['priorities'] = ll_tools_wordset_games_priorities($wordset_id, $uid, $visible_category_ids);
    }
    $sequences = [];
    $configs = [];
    $available_sequence_count = 0;
    $invalid_sequence_count = 0;
    foreach ($visible_category_ids as $category_id) {
        if ($scope !== null && empty($scope['has_progress']) && $category_id !== (int) $scope['starter_category_id']) {
            continue;
        }
        $runtime_config = $scope !== null
            ? ll_tools_wordset_games_learner_lineup_config($wordset_id, $uid, $category_id, $sequence_word_cap, $scope)
            : ll_tools_wordset_games_get_category_lineup_runtime_config($category_id, $sequence_word_cap);
        if (array_key_exists('source_complete', $runtime_config) && empty($runtime_config['source_complete'])) {
            $source_complete = false;
            $source_operation = sanitize_key((string) ($runtime_config['source_operation'] ?? 'lineup_runtime_config'));
            break;
        }
        $configured_word_ids = (array) ($runtime_config['word_ids'] ?? []);
        if (count($configured_word_ids) < $minimum_sequence_length) {
            $invalid_sequence_count++;
            continue;
        }
        $available_sequence_count++;
        $configs[$category_id] = $runtime_config;
    }

    // Rank complete sequences before capping hydration, preserving authored order within each one.
    uasort($configs, static fn($a, $b) => ($b['priority_score'] ?? 0) <=> ($a['priority_score'] ?? 0));
    foreach ($source_complete ? $configs : [] as $category_id => $runtime_config) {
        if ($offline_category_ids === null && count($sequences) >= $sequence_cap) {
            break;
        }

        $wpdb->last_error = '';
        $term = get_term($category_id, 'word-category');
        $term_source_complete = (string) $wpdb->last_error === '';
        $wpdb->last_error = '';
        if (!$term_source_complete) {
            $source_complete = false;
            $source_operation = 'category_term_read';
            break;
        }
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            $available_sequence_count--;
            $invalid_sequence_count++;
            continue;
        }

        $sequence_complete = true;
        $sequence_source_operation = '';
        $sequence = ll_tools_wordset_games_build_lineup_sequence(
            $wordset_id,
            $term,
            $sequence_word_cap,
            $sequence_complete,
            $sequence_source_operation,
            $runtime_config
        );
        if (!$sequence_complete) {
            $source_complete = false;
            $source_operation = sanitize_key($sequence_source_operation !== ''
                ? $sequence_source_operation
                : 'sequence_word_hydration');
            break;
        }
        if ($sequence !== null) {
            $sequences[] = $sequence;
        } else {
            $available_sequence_count--;
            $invalid_sequence_count++;
        }
    }

    if (!$source_complete) {
        $available_sequence_count = 0;
        $invalid_sequence_count = 0;
        $sequences = [];
    }

    return [
        'minimum_word_count' => 1,
        'minimum_sequence_count' => 1,
        'minimum_sequence_length' => $minimum_sequence_length,
        'pool_source' => 'lineup_sequences',
        'category_ids' => $visible_category_ids,
        'enabled_category_count' => count($visible_category_ids),
        'available_sequence_count' => $available_sequence_count,
        'available_sequence_count_is_exact' => $source_complete,
        'invalid_sequence_count' => $source_complete
            ? max($invalid_sequence_count, count($visible_category_ids) - $available_sequence_count)
            : 0,
        'launch_sequence_cap' => $sequence_cap,
        'launch_sequence_count' => count($sequences),
        'sequence_word_cap' => $sequence_word_cap,
        'sequences' => array_values($sequences),
        'words' => [],
        'source_complete' => $source_complete,
        'retryable' => !$source_complete,
        'source_operation' => $source_operation,
        'reason_code' => !$source_complete
            ? 'source_incomplete'
            : ($available_sequence_count > 0 ? '' : 'lineup_not_configured'),
    ];
}

function ll_tools_wordset_games_limit_launch_words(array $words, int $word_cap): array {
    $word_cap = max(1, $word_cap);
    $words = array_values(array_filter($words, 'is_array'));
    if (count($words) <= $word_cap) {
        return $words;
    }

    $groups = [];
    $group_order = [];
    foreach ($words as $word) {
        $category_id = 0;
        if (!empty($word['category_id'])) {
            $category_id = (int) $word['category_id'];
        } elseif (!empty($word['category_ids']) && is_array($word['category_ids'])) {
            $category_id = (int) reset($word['category_ids']);
        }

        $group_key = $category_id > 0 ? (string) $category_id : 'default';
        if (!isset($groups[$group_key])) {
            $groups[$group_key] = [];
            $group_order[] = $group_key;
        }
        $groups[$group_key][] = $word;
    }

    $selected = [];
    $selected_lookup = [];
    while (count($selected) < $word_cap) {
        $added_this_pass = false;
        foreach ($group_order as $group_key) {
            if (empty($groups[$group_key])) {
                continue;
            }

            $word = array_shift($groups[$group_key]);
            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id > 0 && !empty($selected_lookup[$word_id])) {
                continue;
            }

            $selected[] = $word;
            if ($word_id > 0) {
                $selected_lookup[$word_id] = true;
            }
            $added_this_pass = true;

            if (count($selected) >= $word_cap) {
                break;
            }
        }

        if (!$added_this_pass) {
            break;
        }
    }

    if (count($selected) >= $word_cap) {
        return array_slice($selected, 0, $word_cap);
    }

    foreach ($words as $word) {
        $word_id = (int) ($word['id'] ?? 0);
        if ($word_id > 0 && !empty($selected_lookup[$word_id])) {
            continue;
        }

        $selected[] = $word;
        if ($word_id > 0) {
            $selected_lookup[$word_id] = true;
        }

        if (count($selected) >= $word_cap) {
            break;
        }
    }

    return array_slice($selected, 0, $word_cap);
}

/** Keep category pairs together and reserve the most fresh prompts when capping the picture pool. */
function ll_tools_wordset_games_limit_bubble_launch_words(array $words, int $word_cap, array $recent_word_ids = []): array {
    if (count($words) <= $word_cap) { return $words; }

    $recency = array_flip($recent_word_ids);
    $fresh = $older = [];
    if ($recency) {
        foreach ($words as $word) {
            if (isset($recency[$word['id']])) {
                $older[] = $word;
            } else {
                $fresh[] = $word;
            }
        }
        usort($older, static fn(array $left, array $right): int => $recency[$right['id']] <=> $recency[$left['id']]);
        $words = array_merge($fresh, $older);
    }

    // Preserve two usable lesson pairs for the four choices. Spend the
    // remaining slots on outstanding targets, including singleton lessons.
    $targets = array_filter($words, static fn($word) => !empty($word['game_priority']) && !isset($recency[$word['id']]));
    $first_pairs = [];
    foreach ($words as $word) {
        $cid = $word['category_id'];
        if (count($first_pairs[$cid] ?? []) < 2) {
            $first_pairs[$cid][] = $word;
        }
    }
    $first_pairs = array_filter($first_pairs, static fn(array $pair): bool => count($pair) === 2);
    if (count($first_pairs) < 2) {
        if ($targets) {
            $selected = array_slice($targets, 0, $word_cap);
            $remaining = $word_cap - count($selected);
            if (!$remaining) { return $selected; }
            $rest = array_values(array_diff_key($words, $targets));
            return array_merge($selected, ll_tools_wordset_games_limit_bubble_launch_words($rest, $remaining, $recent_word_ids));
        }
        if (!$recency || !$older) { return ll_tools_wordset_games_limit_launch_words($words, $word_cap); }

        $selected = ll_tools_wordset_games_limit_launch_words($fresh, $word_cap);
        $remaining = $word_cap - count($selected);
        return $remaining > 0
            ? array_merge($selected, ll_tools_wordset_games_limit_launch_words($older, $remaining))
            : $selected;
    }
    if ($older) {
        $repeat_count = static fn(array $pair): int => (int) isset($recency[$pair[0]['id']]) + (int) isset($recency[$pair[1]['id']]);
        uasort($first_pairs, static fn(array $left, array $right): int => $repeat_count($left) <=> $repeat_count($right));
    }

    $selected = [];
    foreach ($first_pairs as $pair) {
        if (count($selected) + 2 > $word_cap) { break; }
        foreach ($pair as $word) { $selected[$word['id']] = $word; }
        if ($targets && count($selected) === LL_TOOLS_BUBBLE_POP_CARD_COUNT) {
            foreach ($targets as $word) {
                if (count($selected) >= $word_cap) { break; }
                $selected[$word['id']] = $word;
            }
        }
    }

    if (count($selected) === $word_cap) { return array_values($selected); }
    $paired = $singletons = [];
    foreach ($words as $word) {
        if (isset($selected[$word['id']])) { continue; }
        if (isset($first_pairs[$word['category_id']])) {
            $paired[] = $word;
        } else {
            $singletons[] = $word;
        }
    }

    $remaining = $word_cap - count($selected);
    $backfill = array_slice(ll_tools_wordset_games_limit_launch_words($paired, $remaining), 0, $remaining);
    return array_merge(array_values($selected), $backfill, array_slice($singletons, 0, $remaining - count($backfill)));
}

/** Keep a fresh prompt in the pool even when most remaining category pairs have already played. */
function ll_tools_wordset_games_limit_bubble_cycle_words(array $words, int $word_cap, array $seen): array {
    $selected = ll_tools_wordset_games_limit_bubble_launch_words($words, $word_cap, array_keys($seen));
    foreach ($selected as $word) {
        if (!isset($seen[$word['id']])) {
            return $selected;
        }
    }

    // A wholly played batch can hide fresh singletons. Leave room for their distractors.
    $fresh = array_filter($words, static fn(array $word): bool => !isset($seen[$word['id']]));
    $fresh = array_slice($fresh, 0, max(1, $word_cap - LL_TOOLS_BUBBLE_POP_CARD_COUNT + 1));
    return array_merge($fresh, array_slice($selected, 0, $word_cap - count($fresh)));
}

function ll_tools_wordset_games_collect_visible_words_for_candidate_pool(
    int $wordset_id,
    int $user_id,
    string $game_slug,
    array $candidate_words,
    ?array $visible_categories = null
): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $candidate_words = array_values(array_filter($candidate_words, 'is_array'));
    if ($wordset_id <= 0 || empty($candidate_words)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_categories ??= ll_tools_wordset_games_visible_categories($wordset_id, $uid, $game_slug);
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($visible_categories) || empty($visible_category_ids)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_category_lookup = array_fill_keys($visible_category_ids, true);
    $visible_category_names = [];
    foreach ($visible_categories as $category_row) {
        if (!is_array($category_row)) {
            continue;
        }

        $category_id = (int) ($category_row['id'] ?? 0);
        if ($category_id > 0) {
            $visible_category_names[$category_id] = (string) ($category_row['name'] ?? '');
        }
    }

    $candidate_by_id = [];
    $candidate_ids_by_category = [];
    $candidate_order = [];
    foreach ($candidate_words as $candidate) {
        $word_id = (int) ($candidate['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }

        $category_ids = isset($candidate['category_ids']) && is_array($candidate['category_ids'])
            ? array_values(array_filter(array_map('intval', $candidate['category_ids']), static function (int $category_id) use ($visible_category_lookup): bool {
                return $category_id > 0 && !empty($visible_category_lookup[$category_id]);
            }))
            : [];
        if (empty($category_ids) && !empty($candidate['category_id']) && !empty($visible_category_lookup[(int) $candidate['category_id']])) {
            $category_ids = [(int) $candidate['category_id']];
        }
        if (empty($category_ids)) {
            continue;
        }

        $candidate['category_id'] = (int) reset($category_ids);
        $candidate['category_ids'] = $category_ids;
        $candidate_by_id[$word_id] = $candidate;
        $candidate_order[] = $word_id;
        foreach ($category_ids as $category_id) {
            if (!isset($candidate_ids_by_category[$category_id])) {
                $candidate_ids_by_category[$category_id] = [];
            }
            $candidate_ids_by_category[$category_id][$word_id] = $word_id;
        }
    }
    if (empty($candidate_by_id)) {
        return [
            'categories' => $visible_categories,
            'category_ids' => $visible_category_ids,
            'words' => [],
        ];
    }

    $words_by_id = [];
    foreach ($visible_categories as $category_row) {
        $category_id = is_array($category_row) ? (int) ($category_row['id'] ?? 0) : 0;
        if ($category_id <= 0 || empty($candidate_ids_by_category[$category_id])) {
            continue;
        }

        $term = get_term($category_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($term)
            : ['prompt_type' => 'audio', 'option_type' => 'image'];
        $merged_config = array_merge((array) $config, [
            'prompt_type' => 'audio',
            'option_type' => 'image',
            '__candidate_word_ids' => array_values($candidate_ids_by_category[$category_id]),
        ]);

        $words = ll_tools_child_profile_filter_quiz_rows(ll_get_words_by_category($term, 'image', [$wordset_id], $merged_config), $uid);
        foreach ((array) $words as $word) {
            if (!is_array($word)) {
                continue;
            }

            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id <= 0 || !isset($candidate_by_id[$word_id]) || isset($words_by_id[$word_id])) {
                continue;
            }

            $candidate = $candidate_by_id[$word_id];
            $category_ids = isset($candidate['category_ids']) && is_array($candidate['category_ids'])
                ? array_values(array_filter(array_map('intval', $candidate['category_ids']), static function (int $id): bool {
                    return $id > 0;
                }))
                : [$category_id];
            $category_names = [];
            foreach ($category_ids as $candidate_category_id) {
                $name = (string) ($visible_category_names[$candidate_category_id] ?? '');
                if ($name === '') {
                    $candidate_term = get_term($candidate_category_id, 'word-category');
                    $name = ($candidate_term instanceof WP_Term && !is_wp_error($candidate_term)) ? (string) $candidate_term->name : '';
                }
                if ($name !== '') {
                    $category_names[] = $name;
                }
            }

            $word['category_id'] = (int) ($candidate['category_id'] ?? $category_id);
            $word['category_ids'] = $category_ids;
            $word['category_name'] = (string) ($category_names[0] ?? $term->name);
            $word['category_names'] = array_values(array_unique($category_names));
            $word['progress_status'] = (string) ($candidate['progress_status'] ?? 'new');
            if (isset($candidate['game_priority'])) { $word['game_priority'] = $candidate['game_priority']; }
            $words_by_id[$word_id] = $word;
        }
    }

    $ordered_words = [];
    $seen = [];
    foreach ($candidate_order as $word_id) {
        if (!isset($words_by_id[$word_id]) || isset($seen[$word_id])) {
            continue;
        }

        $word = $words_by_id[$word_id];
        if (!ll_tools_wordset_games_word_has_supported_image($word)) {
            continue;
        }

        $prompt_recording_types = ll_tools_wordset_games_get_word_prompt_recording_types($word);
        if (empty($prompt_recording_types)) {
            continue;
        }

        $word['game_prompt_recording_types'] = $prompt_recording_types;
        $ordered_words[] = $word;
        $seen[$word_id] = true;
    }

    return [
        'categories' => $visible_categories,
        'category_ids' => $visible_category_ids,
        'words' => $ordered_words,
    ];
}

function ll_tools_wordset_games_collect_visible_speaking_words_for_candidate_pool(
    int $wordset_id,
    int $user_id,
    string $game_slug,
    array $candidate_words,
    ?array $visible_categories = null,
    bool $eligibility_only = false
): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $candidate_words = array_values(array_filter($candidate_words, 'is_array'));
    if ($wordset_id <= 0 || empty($candidate_words)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_categories ??= ll_tools_wordset_games_visible_categories($wordset_id, $uid, $game_slug);
    $visible_category_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $visible_categories), static function (int $id): bool {
        return $id > 0;
    }));
    if (empty($visible_categories) || empty($visible_category_ids)) {
        return [
            'categories' => [],
            'category_ids' => [],
            'words' => [],
        ];
    }

    $visible_category_lookup = array_fill_keys($visible_category_ids, true);
    $visible_category_names = [];
    foreach ($visible_categories as $category_row) {
        if (!is_array($category_row)) {
            continue;
        }

        $category_id = (int) ($category_row['id'] ?? 0);
        if ($category_id > 0) {
            $visible_category_names[$category_id] = (string) ($category_row['name'] ?? '');
        }
    }

    $candidate_by_id = [];
    $candidate_ids_by_category = [];
    $candidate_order = [];
    foreach ($candidate_words as $candidate) {
        $word_id = (int) ($candidate['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }

        $category_ids = isset($candidate['category_ids']) && is_array($candidate['category_ids'])
            ? array_values(array_filter(array_map('intval', $candidate['category_ids']), static function (int $category_id) use ($visible_category_lookup): bool {
                return $category_id > 0 && !empty($visible_category_lookup[$category_id]);
            }))
            : [];
        if (empty($category_ids) && !empty($candidate['category_id']) && !empty($visible_category_lookup[(int) $candidate['category_id']])) {
            $category_ids = [(int) $candidate['category_id']];
        }
        if (empty($category_ids)) {
            continue;
        }

        $candidate['category_id'] = (int) reset($category_ids);
        $candidate['category_ids'] = $category_ids;
        $candidate_by_id[$word_id] = $candidate;
        $candidate_order[] = $word_id;
        foreach ($category_ids as $category_id) {
            if (!isset($candidate_ids_by_category[$category_id])) {
                $candidate_ids_by_category[$category_id] = [];
            }
            $candidate_ids_by_category[$category_id][$word_id] = $word_id;
        }
    }
    if (empty($candidate_by_id)) {
        return [
            'categories' => $visible_categories,
            'category_ids' => $visible_category_ids,
            'words' => [],
        ];
    }

    $words_by_id = [];
    foreach ($visible_categories as $category_row) {
        $category_id = is_array($category_row) ? (int) ($category_row['id'] ?? 0) : 0;
        if ($category_id <= 0 || empty($candidate_ids_by_category[$category_id])) {
            continue;
        }

        $term = get_term($category_id, 'word-category');
        if (!($term instanceof WP_Term) || is_wp_error($term)) {
            continue;
        }

        $config = function_exists('ll_tools_get_category_quiz_config')
            ? ll_tools_get_category_quiz_config($term)
            : ['prompt_type' => 'text_title', 'option_type' => 'text_title'];
        $merged_config = array_merge((array) $config, [
            'prompt_type' => 'text_title',
            'option_type' => 'text_title',
            '__candidate_word_ids' => array_values($candidate_ids_by_category[$category_id]),
            '__eligibility_projection' => $eligibility_only,
        ]);

        $words = ll_tools_child_profile_filter_quiz_rows(ll_get_words_by_category($term, 'text_title', [$wordset_id], $merged_config), $uid);
        foreach ((array) $words as $word) {
            if (!is_array($word)) {
                continue;
            }

            $word_id = (int) ($word['id'] ?? 0);
            if ($word_id <= 0 || !isset($candidate_by_id[$word_id]) || isset($words_by_id[$word_id])) {
                continue;
            }

            $candidate = $candidate_by_id[$word_id];
            $category_ids = isset($candidate['category_ids']) && is_array($candidate['category_ids'])
                ? array_values(array_filter(array_map('intval', $candidate['category_ids']), static function (int $id): bool {
                    return $id > 0;
                }))
                : [$category_id];
            $category_names = [];
            foreach ($category_ids as $candidate_category_id) {
                $name = (string) ($visible_category_names[$candidate_category_id] ?? '');
                if ($name === '') {
                    $candidate_term = get_term($candidate_category_id, 'word-category');
                    $name = ($candidate_term instanceof WP_Term && !is_wp_error($candidate_term)) ? (string) $candidate_term->name : '';
                }
                if ($name !== '') {
                    $category_names[] = $name;
                }
            }

            $word['category_id'] = (int) ($candidate['category_id'] ?? $category_id);
            $word['category_ids'] = $category_ids;
            $word['category_name'] = (string) ($category_names[0] ?? $term->name);
            $word['category_names'] = array_values(array_unique($category_names));
            $word['progress_status'] = (string) ($candidate['progress_status'] ?? 'mastered');
            if (isset($candidate['game_priority'])) { $word['game_priority'] = $candidate['game_priority']; }
            $words_by_id[$word_id] = $word;
        }
    }

    $ordered_words = [];
    $seen = [];
    foreach ($candidate_order as $word_id) {
        if (!isset($words_by_id[$word_id]) || isset($seen[$word_id])) {
            continue;
        }

        $ordered_words[] = $words_by_id[$word_id];
        $seen[$word_id] = true;
    }

    return [
        'categories' => $visible_categories,
        'category_ids' => $visible_category_ids,
        'words' => $ordered_words,
    ];
}

function ll_tools_wordset_games_build_practice_launch_pool(
    int $wordset_id,
    int $user_id = 0,
    string $game_slug = '',
    ?array $offline_category_ids = null,
    array $recent_word_ids = [],
    ?array $cycle_word_ids = null,
    bool $starter_only = false
): array {
    $cap = ll_tools_wordset_games_space_shooter_launch_word_cap();
    if ($game_slug === 'bubble-pop') {
        $cap = ll_tools_wordset_games_bubble_pop_launch_word_cap();
    } elseif ($game_slug === 'unscramble') {
        $cap = ll_tools_wordset_games_unscramble_launch_word_cap();
    }
    $plan = ll_tools_wordset_games_build_practice_deferred_count_pool(
        $wordset_id, $user_id, $game_slug, $cap, $offline_category_ids, null, $recent_word_ids, $cycle_word_ids, $starter_only
    );
    return ll_tools_wordset_games_hydrate_practice_plan($wordset_id, $user_id, $game_slug, $cap, $plan, $offline_category_ids);
}

/** Hydrate only the selected candidates, using identical media and conflict data for the picture games. */
function ll_tools_wordset_games_hydrate_practice_plan(
    int $wordset_id, int $user_id, string $game_slug, int $cap, array $plan, ?array $offline_category_ids = null
): array {
    $categories = $plan['categories'];
    $words = [];
    foreach (array_chunk($plan['launch_candidate_words'], min($cap, 100)) as $batch) {
        if ($game_slug === 'unscramble') {
            $rows = ll_tools_wordset_games_prepare_unscramble_candidates($wordset_id, $user_id, $batch, $categories);
        } else {
            $collected = ll_tools_wordset_games_collect_visible_words_for_candidate_pool(
                $wordset_id, $user_id, $game_slug, $batch, $categories
            );
            $rows = $collected['words'];
        }
        if ($offline_category_ids === null && !empty($rows)) {
            $rows = ll_tools_attach_user_practice_progress_to_words($rows, (int) ($user_id ?: get_current_user_id()));
        }
        array_push($words, ...$rows);
    }
    return [
        'slug' => $game_slug,
        'minimum_word_count' => $plan['minimum_word_count'],
        'available_word_count' => $plan['available_word_count'],
        'launch_word_cap' => $offline_category_ids === null ? $cap : count($words),
        'launch_word_count' => count($words),
        'launchable' => count($words) >= $plan['minimum_word_count'],
        'pool_source' => substr($plan['pool_source'], 0, -strlen('_deferred_count')),
        'source_complete' => $plan['source_complete'],
        'category_ids' => $plan['category_ids'],
        'enabled_category_count' => count($plan['category_ids']),
        'words' => $words,
    ] + array_intersect_key($plan, ['bubble_cycle' => true]);
}

function ll_tools_wordset_games_collect_speaking_ipa_map(array $word_ids, string $recording_type = ''): array {
    $word_ids = array_values(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    }));
    $target_type = ll_tools_normalize_practice_recording_type_slug($recording_type);
    if (empty($word_ids)) {
        return [];
    }

    $audio_posts = get_posts([
        'post_type' => 'word_audio',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'all',
        'orderby' => 'date',
        'order' => 'DESC',
        'post_parent__in' => $word_ids,
        'suppress_filters' => true,
        'no_found_rows' => true,
    ]);
    if (empty($audio_posts)) {
        return [];
    }

    $audio_ids = [];
    $audio_posts_by_word = [];
    foreach ($audio_posts as $audio_post) {
        if (!($audio_post instanceof WP_Post)) {
            continue;
        }
        $audio_ids[] = (int) $audio_post->ID;
        $parent_id = (int) $audio_post->post_parent;
        if ($parent_id <= 0) {
            continue;
        }
        if (!isset($audio_posts_by_word[$parent_id])) {
            $audio_posts_by_word[$parent_id] = [];
        }
        $audio_posts_by_word[$parent_id][] = $audio_post;
    }

    if (!empty($audio_ids)) {
        update_postmeta_cache($audio_ids);
        update_object_term_cache($audio_ids, 'word_audio');
    }

    $map = [];
    foreach ($audio_posts_by_word as $word_id => $word_audio_posts) {
        if ($target_type !== '') {
            $word_audio_posts = array_values(array_filter($word_audio_posts, static function ($audio_post) use ($target_type): bool {
                if (!($audio_post instanceof WP_Post)) {
                    return false;
                }

                $entry_type = ll_tools_wordset_games_get_audio_recording_type($audio_post);

                return $entry_type === $target_type;
            }));
        }
        if (empty($word_audio_posts)) {
            continue;
        }

        $preferred_speaker = function_exists('ll_tools_get_preferred_speaker_from_audio_posts')
            ? ll_tools_get_preferred_speaker_from_audio_posts($word_audio_posts)
            : 0;
        $prioritized_audio = function_exists('ll_get_prioritized_audio')
            ? ll_get_prioritized_audio($word_audio_posts, $preferred_speaker)
            : null;

        $candidate_audio_posts = [];
        if ($prioritized_audio instanceof WP_Post) {
            $candidate_audio_posts[] = $prioritized_audio;
        }
        foreach ($word_audio_posts as $audio_post) {
            if (!($audio_post instanceof WP_Post)) {
                continue;
            }
            if ($prioritized_audio instanceof WP_Post && (int) $audio_post->ID === (int) $prioritized_audio->ID) {
                continue;
            }
            $candidate_audio_posts[] = $audio_post;
        }

        foreach ($candidate_audio_posts as $audio_post) {
            $ipa = trim((string) get_post_meta($audio_post->ID, 'recording_ipa', true));
            if ($ipa !== '') {
                $map[(int) $word_id] = $ipa;
                break;
            }
        }
    }

    return $map;
}

function ll_tools_wordset_games_get_speaking_prompt_text(array $word): string {
    if (empty($word['image'])) {
        $translation = trim((string) ($word['translation'] ?? ''));
        if ($translation !== '') {
            return $translation;
        }
    }

    $prompt = trim((string) ($word['prompt_label'] ?? ''));
    if ($prompt !== '') {
        return $prompt;
    }

    $label = trim((string) ($word['label'] ?? ''));
    if ($label !== '') {
        return $label;
    }

    return trim((string) ($word['title'] ?? ''));
}

function ll_tools_wordset_games_build_speaking_practice_pool(int $wordset_id, int $user_id = 0, string $game_slug = 'speaking-practice'): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $minimum_word_count = ll_tools_wordset_games_min_word_count();
    if ($wordset_id <= 0) {
        return [
            'minimum_word_count' => $minimum_word_count,
            'pool_source' => 'disabled',
            'category_ids' => [],
            'words' => [],
            'target_field' => '',
            'target_label' => '',
            'enabled' => false,
            'reason_code' => 'invalid_wordset',
        ];
    }

    $config = function_exists('ll_tools_get_wordset_speaking_game_config')
        ? ll_tools_get_wordset_speaking_game_config([$wordset_id], true)
        : [
            'enabled' => false,
            'provider' => '',
            'provider_label' => '',
            'uses_local_browser' => false,
            'local_endpoint' => '',
            'service_enabled' => false,
            'target' => 'recording_text',
            'target_label' => __('Written text', 'll-tools-text-domain'),
        ];
    $target_field = sanitize_key((string) ($config['target'] ?? 'recording_text'));
    $target_label = (string) ($config['target_label'] ?? __('Written text', 'll-tools-text-domain'));
    if (function_exists('ll_tools_user_can_access_wordset_speaking_games') && !ll_tools_user_can_access_wordset_speaking_games($wordset_id, $uid)) {
        return [
            'minimum_word_count' => $minimum_word_count,
            'pool_source' => 'access_restricted',
            'category_ids' => [],
            'words' => [],
            'target_field' => $target_field,
            'target_label' => $target_label,
            'enabled' => false,
            'reason_code' => 'speaking_access_restricted',
            'provider' => (string) ($config['provider'] ?? ''),
            'provider_label' => (string) ($config['provider_label'] ?? ''),
            'service_enabled' => !empty($config['service_enabled']),
        ];
    }
    if (empty($config['enabled'])) {
        return [
            'minimum_word_count' => $minimum_word_count,
            'pool_source' => 'stt_disabled',
            'category_ids' => [],
            'words' => [],
            'target_field' => $target_field,
            'target_label' => $target_label,
            'enabled' => false,
            'reason_code' => 'stt_not_enabled',
            'provider' => (string) ($config['provider'] ?? ''),
            'provider_label' => (string) ($config['provider_label'] ?? ''),
            'service_enabled' => !empty($config['service_enabled']),
        ];
    }

    $scope = ll_tools_wordset_games_progress_scope($wordset_id, $uid);
    $collected = function_exists('ll_tools_wordset_games_collect_visible_speaking_words')
        ? ll_tools_wordset_games_collect_visible_speaking_words($wordset_id, $uid, $game_slug)
        : ll_tools_wordset_games_collect_visible_words($wordset_id, $uid, $game_slug);
    $categories = isset($collected['categories']) && is_array($collected['categories']) ? $collected['categories'] : [];
    $words = isset($collected['words']) && is_array($collected['words']) ? $collected['words'] : [];
    $word_ids = array_values(array_filter(array_map(static function ($row): int {
        return is_array($row) ? (int) ($row['id'] ?? 0) : 0;
    }, $words), static function (int $id): bool {
        return $id > 0;
    }));
    $priorities = ll_tools_wordset_games_priorities($wordset_id, $uid, $collected['category_ids']);
    $statuses = ll_tools_wordset_games_speaking_statuses($uid, $word_ids, $scope['has_progress'], $complete, $rows);
    $ranks = [];
    foreach (array_chunk($words, 250) as $batch) {
        $by_word = array_column($batch, 'category_ids', 'id');
        $ranks += ll_tools_wordset_games_rank_batch($priorities, array_intersect_key($rows, $by_word), $by_word);
    }

    $eligible_words = [];
    foreach ($words as $word) {
        if (!is_array($word)) {
            continue;
        }

        $word_id = (int) ($word['id'] ?? 0);
        if ($word_id <= 0) {
            continue;
        }

        $status = $statuses[$word_id] ?? null;
        if ($status === null || (!$scope['has_progress'] && !in_array($scope['starter_category_id'], $word['category_ids'] ?? [], true))) {
            continue;
        }

        $prompt_text = ll_tools_wordset_games_get_speaking_prompt_text($word);
        if ($prompt_text === '') {
            $prompt_text = trim((string) ($word['title'] ?? ''));
        }
        $isolation_audio = ll_tools_wordset_games_get_audio_details($word_id, 'isolation', [
            'speaking_short_only' => true,
            'target_field' => $target_field,
        ]);
        $best_correct_audio_url = trim((string) ($isolation_audio['url'] ?? ''));
        if ($best_correct_audio_url === '') {
            continue;
        }

        $word['recording_text'] = trim((string) ($isolation_audio['recording_text'] ?? ''));
        $word['recording_ipa'] = trim((string) ($isolation_audio['recording_ipa'] ?? ''));

        $target_text = ($target_field === 'recording_ipa')
            ? trim((string) ($word['recording_ipa'] ?? ''))
            : ll_tools_get_wordset_speaking_game_target_value($word_id, $target_field, $word);
        if ($target_text === '') {
            continue;
        }

        $display_texts = ll_tools_wordset_games_get_speaking_display_texts($word_id, $target_field, $word);

        $word['speaking_target_field'] = $target_field;
        $word['speaking_target_label'] = $target_label;
        $word['speaking_target_text'] = $target_text;
        $word['speaking_prompt_text'] = $prompt_text;
        $word['speaking_prompt_type'] = !empty($word['image']) ? 'image' : 'text';
        $word['speaking_display_texts'] = $display_texts;
        $word['speaking_best_correct_audio_url'] = $best_correct_audio_url;
        $word['progress_status'] = $status;
        $word['game_priority'] = $ranks[$word_id] ?? 0;
        $eligible_words[] = $word;
    }

    usort($eligible_words, 'll_tools_wordset_games_compare_speaking_candidates');
    if (!empty($eligible_words) && function_exists('ll_tools_attach_user_practice_progress_to_words')) {
        $eligible_words = ll_tools_attach_user_practice_progress_to_words($eligible_words, $uid);
    }

    return [
        'minimum_word_count' => $minimum_word_count,
        'pool_source' => 'mastered',
        'category_ids' => isset($collected['category_ids']) && is_array($collected['category_ids']) ? $collected['category_ids'] : [],
        'words' => array_values($eligible_words),
        'target_field' => $target_field,
        'target_label' => $target_label,
        'enabled' => true,
        'reason_code' => count($eligible_words) >= $minimum_word_count ? '' : 'not_enough_words',
        'provider' => (string) ($config['provider'] ?? ''),
        'provider_label' => (string) ($config['provider_label'] ?? ''),
        'service_enabled' => !empty($config['service_enabled']),
        'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($config['provider'] ?? ''), (string) ($config['local_endpoint'] ?? '')),
    ];
}

function ll_tools_wordset_games_build_speaking_word_entry(array $word, string $target_field, string $target_label): ?array {
    $word_id = (int) ($word['id'] ?? 0);
    if ($word_id <= 0) {
        return null;
    }

    $prompt_text = ll_tools_wordset_games_get_speaking_prompt_text($word);
    if ($prompt_text === '') {
        $prompt_text = trim((string) ($word['title'] ?? ''));
    }
    $isolation_audio = ll_tools_wordset_games_get_audio_details($word_id, 'isolation', [
        'speaking_short_only' => true,
        'target_field' => $target_field,
    ]);
    $best_correct_audio_url = trim((string) ($isolation_audio['url'] ?? ''));
    if ($best_correct_audio_url === '') {
        return null;
    }

    $word['recording_text'] = trim((string) ($isolation_audio['recording_text'] ?? ''));
    $word['recording_ipa'] = trim((string) ($isolation_audio['recording_ipa'] ?? ''));

    $target_text = ($target_field === 'recording_ipa')
        ? trim((string) ($word['recording_ipa'] ?? ''))
        : ll_tools_get_wordset_speaking_game_target_value($word_id, $target_field, $word);
    if ($target_text === '') {
        return null;
    }

    $word['speaking_target_field'] = $target_field;
    $word['speaking_target_label'] = $target_label;
    $word['speaking_target_text'] = $target_text;
    $word['speaking_prompt_text'] = $prompt_text;
    $word['speaking_prompt_type'] = !empty($word['image']) ? 'image' : 'text';
    $word['speaking_display_texts'] = ll_tools_wordset_games_get_speaking_display_texts($word_id, $target_field, $word);
    $word['speaking_best_correct_audio_url'] = $best_correct_audio_url;
    $word['progress_status'] = (string) ($word['progress_status'] ?? 'mastered');

    return $word;
}

function ll_tools_wordset_games_prepare_speaking_candidates(
    int $wordset_id, int $user_id, string $game_slug, array $candidate_words, string $target_field, string $target_label,
    bool $require_image, ?array $visible_categories = null
): array {
    $collected = ll_tools_wordset_games_collect_visible_speaking_words_for_candidate_pool(
        $wordset_id, $user_id, $game_slug, $candidate_words, $visible_categories
    );
    $words = [];
    foreach ($collected['words'] as $word) {
        if ($require_image && !ll_tools_wordset_games_word_has_supported_image($word)) { continue; }
        $entry = ll_tools_wordset_games_build_speaking_word_entry($word, $target_field, $target_label);
        if (is_array($entry)) { $words[] = $entry; }
    }
    return $words;
}

function ll_tools_wordset_games_build_speaking_launch_pool(int $wordset_id, int $user_id = 0, string $game_slug = 'speaking-practice', bool $require_image = false): array {
    $game_slug = sanitize_key($game_slug);
    $launch_word_cap = $game_slug === 'speaking-stack'
        ? ll_tools_wordset_games_speaking_stack_launch_word_cap()
        : ll_tools_wordset_games_speaking_practice_launch_word_cap();
    $candidate_word_cap = max($launch_word_cap, $launch_word_cap * 3);
    $count_pool = ll_tools_wordset_games_build_speaking_deferred_count_pool($wordset_id, $user_id, $game_slug, $require_image, $candidate_word_cap);
    $minimum_word_count = max(1, (int) ($count_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()));
    $available_word_count = max(0, (int) ($count_pool['available_word_count'] ?? 0));
    $target_field = (string) ($count_pool['target_field'] ?? '');
    $target_label = (string) ($count_pool['target_label'] ?? '');
    $base = [
        'minimum_word_count' => $minimum_word_count,
        'pool_source' => $require_image ? 'speaking_stack' : 'mastered',
        'category_ids' => isset($count_pool['category_ids']) && is_array($count_pool['category_ids']) ? $count_pool['category_ids'] : [],
        'available_word_count' => $available_word_count,
        'launch_word_cap' => $launch_word_cap,
        'launch_word_count' => 0,
        'launchable' => $available_word_count >= $minimum_word_count,
        'words' => [],
        'target_field' => $target_field,
        'target_label' => $target_label,
        'enabled' => !empty($count_pool['enabled']),
        'reason_code' => (string) ($count_pool['reason_code'] ?? ($available_word_count >= $minimum_word_count ? '' : 'not_enough_words')),
        'provider' => (string) ($count_pool['provider'] ?? ''),
        'provider_label' => (string) ($count_pool['provider_label'] ?? ''),
        'service_enabled' => !empty($count_pool['service_enabled']),
        'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($count_pool['provider'] ?? ''), (string) ($count_pool['local_endpoint'] ?? '')),
    ];
    if (empty($base['enabled']) || empty($base['service_enabled']) || $target_field === '') {
        return $base;
    }

    $candidate_words = isset($count_pool['launch_candidate_words']) && is_array($count_pool['launch_candidate_words'])
        ? array_values(array_filter($count_pool['launch_candidate_words'], 'is_array'))
        : [];
    if (empty($candidate_words)) {
        return $base;
    }

    $launch_words = ll_tools_wordset_games_prepare_speaking_candidates(
        $wordset_id, $user_id, $game_slug, $candidate_words, $target_field, $target_label, $require_image
    );
    if (count($launch_words) > $launch_word_cap) {
        $launch_words = array_slice($launch_words, 0, $launch_word_cap);
    }

    if (!empty($launch_words) && function_exists('ll_tools_attach_user_practice_progress_to_words')) {
        $launch_words = ll_tools_attach_user_practice_progress_to_words($launch_words, (int) ($user_id ?: get_current_user_id()));
    }

    $base['words'] = array_values($launch_words);
    $base['launch_word_count'] = count($launch_words);

    return $base;
}

function ll_tools_wordset_games_public_local_endpoint(string $provider, string $endpoint): string {
    return sanitize_key($provider) === 'local_browser' ? trim($endpoint) : '';
}

function ll_tools_wordset_games_build_speaking_stack_pool(int $wordset_id, int $user_id = 0): array {
    $speaking_pool = ll_tools_wordset_games_build_speaking_practice_pool($wordset_id, $user_id, 'speaking-stack');
    $eligible_words = isset($speaking_pool['words']) && is_array($speaking_pool['words'])
        ? array_values(array_filter($speaking_pool['words'], static function ($word): bool {
            return is_array($word) && ll_tools_wordset_games_word_has_supported_image($word);
        }))
        : [];

    return [
        'minimum_word_count' => (int) ($speaking_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()),
        'pool_source' => 'speaking_stack',
        'category_ids' => isset($speaking_pool['category_ids']) && is_array($speaking_pool['category_ids']) ? $speaking_pool['category_ids'] : [],
        'words' => $eligible_words,
        'target_field' => (string) ($speaking_pool['target_field'] ?? ''),
        'target_label' => (string) ($speaking_pool['target_label'] ?? ''),
        'enabled' => !empty($speaking_pool['enabled']),
        'reason_code' => count($eligible_words) >= (int) ($speaking_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count())
            ? ''
            : (!empty($speaking_pool['reason_code']) ? (string) $speaking_pool['reason_code'] : 'not_enough_words'),
        'provider' => (string) ($speaking_pool['provider'] ?? ''),
        'provider_label' => (string) ($speaking_pool['provider_label'] ?? ''),
        'service_enabled' => !empty($speaking_pool['service_enabled']),
        'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($speaking_pool['provider'] ?? ''), (string) ($speaking_pool['local_endpoint'] ?? '')),
    ];
}

function ll_tools_wordset_games_get_audio_recording_type($audio_post): string {
    $audio_post_id = $audio_post instanceof WP_Post
        ? (int) $audio_post->ID
        : (int) $audio_post;
    if ($audio_post_id <= 0) {
        return '';
    }

    $meta_type = ll_tools_normalize_practice_recording_type_slug((string) get_post_meta($audio_post_id, 'recording_type', true));
    if ($meta_type !== '') {
        return $meta_type;
    }

    $terms = get_the_terms($audio_post_id, 'recording_type');
    if (!is_array($terms)) {
        return '';
    }

    foreach ($terms as $term) {
        if (!($term instanceof WP_Term)) {
            continue;
        }

        $slug = ll_tools_normalize_practice_recording_type_slug((string) $term->slug);
        if ($slug !== '') {
            return $slug;
        }
    }

    return '';
}

function ll_tools_wordset_games_build_space_shooter_pool(int $wordset_id, int $user_id = 0): array {
    return ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $user_id, 'space-shooter');
}

function ll_tools_wordset_games_build_bubble_pop_pool(int $wordset_id, int $user_id = 0): array {
    return ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $user_id, 'bubble-pop');
}

function ll_tools_wordset_games_pool_category_ids(array $pool): array {
    return array_values(array_filter(array_map('intval', (array) ($pool['category_ids'] ?? [])), static function (int $id): bool {
        return $id > 0;
    }));
}

function ll_tools_wordset_games_finalize_deferred_count_pool(array $source_pool, string $slug, int $launch_word_cap): array {
    $minimum_word_count = max(1, (int) ($source_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()));
    $available_word_count = max(0, (int) ($source_pool['available_word_count'] ?? 0));
    $resolved_launch_word_cap = max($minimum_word_count, $launch_word_cap);

    return [
        'slug' => sanitize_key($slug),
        'minimum_word_count' => $minimum_word_count,
        'available_word_count' => $available_word_count,
        'launch_word_cap' => $resolved_launch_word_cap,
        'launch_word_count' => min($available_word_count, $resolved_launch_word_cap),
        'launchable' => $available_word_count >= $minimum_word_count,
        'pool_source' => isset($source_pool['pool_source']) ? (string) $source_pool['pool_source'] : 'deferred_count',
        'source_complete' => !empty($source_pool['source_complete']),
        'category_ids' => ll_tools_wordset_games_pool_category_ids($source_pool),
        'words' => [],
    ];
}

function ll_tools_wordset_games_query_progress_word_ids_for_wordset(
    int $wordset_id,
    int $user_id,
    int $limit = 0,
    int $offset = 0,
    ?bool &$complete = null
): array {
    global $wpdb;

    $complete = false;
    $wordset_id = max(0, $wordset_id);
    $user_id = max(0, $user_id);
    if ($wordset_id <= 0 || $user_id <= 0 || !function_exists('ll_tools_user_progress_table_names')) {
        return [];
    }

    $tables = ll_tools_user_progress_table_names();
    $progress_table = isset($tables['words']) ? (string) $tables['words'] : '';
    if ($progress_table === '') {
        return [];
    }

    $limit = max(0, $limit);
    $offset = max(0, $offset);
    $limit_sql = '';
    $params = [
        'words',
        'publish',
        'wordset',
        $wordset_id,
        $user_id,
    ];
    if ($limit > 0) {
        $limit_sql = ' LIMIT %d OFFSET %d';
        $params[] = min(500, $limit);
        $params[] = $offset;
    }

    $sql = $wpdb->prepare(
        "
        SELECT DISTINCT progress.word_id
        FROM {$progress_table} progress
        INNER JOIN {$wpdb->posts} p
            ON p.ID = progress.word_id
           AND p.post_type = %s
           AND p.post_status = %s
        INNER JOIN {$wpdb->term_relationships} wordset_rel
            ON wordset_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} wordset_tt
            ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
           AND wordset_tt.taxonomy = %s
           AND wordset_tt.term_id = %d
        WHERE progress.user_id = %d
        ORDER BY p.post_date DESC, p.ID DESC
        {$limit_sql}
        ",
        $params
    );

    $ids = $wpdb->get_col($sql);
    $complete = $wpdb->last_error === '';
    return array_values(array_unique(array_filter(array_map('intval', (array) $ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
}

function ll_tools_wordset_games_query_word_ids_for_category_batch(
    int $wordset_id,
    int $category_id,
    int $limit,
    int $offset = 0,
    ?bool &$complete = null,
    bool $picture_media = false
): array {
    global $wpdb;

    $complete = false;
    $wordset_id = max(0, $wordset_id);
    $category_id = max(0, $category_id);
    $limit = max(1, min(500, $limit));
    $offset = max(0, $offset);
    if ($wordset_id <= 0 || $category_id <= 0) {
        return [];
    }

    $media = $picture_media ? ll_tools_wordset_games_picture_media_sql() : '';
    $sql = $wpdb->prepare(
        "
        SELECT DISTINCT p.ID
        FROM {$wpdb->posts} p
        INNER JOIN {$wpdb->term_relationships} wordset_rel
            ON wordset_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} wordset_tt
            ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
           AND wordset_tt.taxonomy = %s
           AND wordset_tt.term_id = %d
        INNER JOIN {$wpdb->term_relationships} category_rel
            ON category_rel.object_id = p.ID
        INNER JOIN {$wpdb->term_taxonomy} category_tt
            ON category_tt.term_taxonomy_id = category_rel.term_taxonomy_id
           AND category_tt.taxonomy = %s
           AND category_tt.term_id = %d
        WHERE p.post_type = %s
          AND p.post_status = %s $media
        ORDER BY p.post_date DESC, p.ID DESC
        LIMIT %d OFFSET %d
        ",
        'wordset',
        $wordset_id,
        'word-category',
        $category_id,
        'words',
        'publish',
        $limit,
        $offset
    );

    $ids = $wpdb->get_col($sql);
    $complete = $wpdb->last_error === '';
    return array_values(array_unique(array_filter(array_map('intval', (array) $ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
}

function ll_tools_wordset_games_collect_practice_candidate_rows_for_word_ids(
    array $word_ids,
    int $user_id,
    array $visible_category_ids,
    ?bool &$complete = null,
    array $priorities = []
): array {
    $candidates = ll_tools_wordset_games_scoped_candidate_rows($word_ids, $user_id, $visible_category_ids, $complete, $priorities);
    if (!$candidates) {
        return [];
    }
    $word_ids = array_column($candidates, 'id');
    $image_data_complete = $recording_data_complete = false;
    $has_image_by_word = function_exists('ll_tools_get_word_effective_image_presence_map')
        ? ll_tools_get_word_effective_image_presence_map($word_ids, $image_data_complete)
        : [];
    $supported_image_word_lookup = ll_tools_wordset_games_supported_image_word_lookup($word_ids, $has_image_by_word);
    $recording_types_by_word = function_exists('ll_tools_get_word_practice_recording_types_map')
        ? ll_tools_get_word_practice_recording_types_map($word_ids, $recording_data_complete)
        : [];
    $complete = $complete && $image_data_complete && $recording_data_complete;
    $allowed_recording_types = array_flip(ll_tools_wordset_games_prompt_recording_types());

    $rows = [];
    foreach ($candidates as $candidate) {
        $word_id = $candidate['id'];
        if (empty($supported_image_word_lookup[$word_id])) {
            continue;
        }

        $recording_types = isset($recording_types_by_word[$word_id]) && is_array($recording_types_by_word[$word_id])
            ? $recording_types_by_word[$word_id]
            : [];
        $has_prompt_recording = false;
        foreach ($recording_types as $recording_type) {
            $recording_type = ll_tools_normalize_practice_recording_type_slug((string) $recording_type);
            if ($recording_type !== '' && isset($allowed_recording_types[$recording_type])) {
                $has_prompt_recording = true;
                break;
            }
        }
        if (!$has_prompt_recording) {
            continue;
        }

        $rows[] = $candidate;
    }

    return $rows;
}

/** Yield each candidate once while keeping WordPress queries and game eligibility checks bounded. */
function ll_tools_wordset_games_practice_id_batches(
    int $wordset_id,
    int $user_id,
    array $category_ids,
    bool $use_progress,
    int $batch_size,
    ?bool &$complete = null
): Generator {
    $complete = true;
    if (!$category_ids) {
        return;
    }
    if ($use_progress) {
        for ($offset = 0; ; $offset += $batch_size) {
            $ids = ll_tools_wordset_games_query_progress_word_ids_for_wordset($wordset_id, $user_id, $batch_size, $offset, $complete);
            if ($ids) {
                yield $ids;
            }
            if (count($ids) < $batch_size) {
                return;
            }
        }
    }

    $seen = [];
    foreach ($category_ids as $category_id) {
        for ($offset = 0; ; $offset += $batch_size) {
            $ids = ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, $category_id, $batch_size, $offset, $batch_complete);
            $complete = $complete && $batch_complete;
            $fresh = [];
            foreach ($ids as $id) {
                if (!isset($seen[$id])) {
                    $fresh[] = $id;
                    $seen[$id] = true;
                }
            }
            if ($fresh) {
                yield $fresh;
            }
            if (count($ids) < $batch_size) {
                break;
            }
        }
    }
}

function ll_tools_wordset_games_allow_starter_top_up(int $wordset_id): bool {
    $setting = ll_tools_get_checked_term_meta($wordset_id, 'll_tools_games_allow_starter_top_up', $complete);
    return $complete && ($setting === '1' || ($setting === '' && ll_tools_wordset_auto_picture_games($wordset_id)));
}

function ll_tools_wordset_games_build_practice_deferred_count_pool(
    int $wordset_id,
    int $user_id = 0,
    string $game_slug = '',
    int $launch_word_cap = 0,
    ?array $offline_category_ids = null,
    ?array $bubble_count_category_ids = null,
    array $recent_word_ids = [],
    ?array $cycle_word_ids = null,
    bool $starter_only = false,
    int $picture_starter_id = 0,
    ?array $game_lesson = null
): array {
    $uid = $offline_category_ids === null ? (int) ($user_id ?: get_current_user_id()) : 0;
    // A lesson row has already passed visibility, ownership and game checks in
    // ll_tools_wordset_games_lesson_options(). Never accept a client-provided row.
    $complete = true;
    $categories = $game_lesson !== null ? [$game_lesson] : ll_tools_wordset_games_visible_categories(
        $wordset_id, $uid, $picture_starter_id ? 'frog-pond' : $game_slug, $complete, $operation, $offline_category_ids
    );
    $use_progress = false;
    // Both picture games use the existing bounded cycle protocol. Only the
    // authenticated, server-scoped candidate set can supply words or choices.
    $cycle_enabled = in_array($game_slug, ['bubble-pop', 'space-shooter'], true)
        && $offline_category_ids === null && $uid > 0 && $cycle_word_ids !== null;
    $cycle_source_complete = $complete;
    if ($game_lesson === null && $offline_category_ids === null && $categories) {
        $scope = $starter_only
            ? ['has_progress' => false, 'starter_category_id' => ll_tools_wordset_games_starter_category_id($wordset_id, $scope_complete, $game_slug, $uid)]
            : ll_tools_wordset_games_progress_scope($wordset_id, $uid, $scope_complete, $game_slug);
        $cycle_source_complete = $cycle_source_complete && $scope_complete;
        $use_progress = $scope['has_progress'];
        if (!$use_progress) {
            $starter_id = $picture_starter_id ?: $scope['starter_category_id'];
            $categories = array_values(array_filter($categories, static function (array $category) use ($starter_id): bool {
                return (int) $category['id'] === $starter_id;
            }));
        }
    }
    $category_ids = array_column($categories, 'id');
    $share_bubble_count = $game_slug === 'space-shooter' && $bubble_count_category_ids === $category_ids;
    $check_captions = $game_slug === 'bubble-pop' || $share_bubble_count;
    $batch_size = $game_slug === 'unscramble'
        ? ll_tools_wordset_games_unscramble_candidate_word_cap($launch_word_cap ?: ll_tools_wordset_games_unscramble_launch_word_cap())
        : ($launch_word_cap > 0 ? max(50, min(500, $launch_word_cap * 4)) : 250);
    $priorities = $launch_word_cap > 0 ? ll_tools_wordset_games_priorities($wordset_id, $uid, $category_ids) : [];
    $groups = [];
    $cycle_lookup = $cycle_enabled ? array_fill_keys($cycle_word_ids, true) : [];
    $recent_lookup = ($game_slug === 'bubble-pop' || $cycle_enabled) && $offline_category_ids === null
        ? ($cycle_enabled ? $cycle_lookup : array_fill_keys($recent_word_ids, true))
        : [];
    $retained_by_category = [];
    $count = 0;
    $bubble_count = 0;
    $cycle_remaining = 0;
    $caption_data_complete = true;
    $outside_starter_count = 0;
    $has_mastered = false;
    foreach (ll_tools_wordset_games_practice_id_batches($wordset_id, $uid, $category_ids, $use_progress, $batch_size, $ids_complete) as $ids) {
        if ($game_slug === 'unscramble') {
            $candidates = ll_tools_wordset_games_scoped_candidate_rows($ids, $uid, $category_ids, $rows_complete, $priorities);
            $cycle_source_complete = $cycle_source_complete && $rows_complete;
            $projected = ll_tools_wordset_games_prepare_unscramble_candidates($wordset_id, $uid, $candidates, $categories, true);
            $eligible = array_fill_keys(array_column($projected, 'id'), true);
            $rows = array_filter($candidates, static function (array $row) use ($eligible): bool {
                return isset($eligible[$row['id']]);
            });
        } else {
            $rows = ll_tools_wordset_games_collect_practice_candidate_rows_for_word_ids($ids, $uid, $category_ids, $rows_complete, $priorities);
            $cycle_source_complete = $cycle_source_complete && $rows_complete;
        }
        $captioned = $check_captions
            ? ll_tools_wordset_games_bubble_captioned_words(array_column($rows, 'id'), $wordset_id, $caption_data_complete)
            : [];
        if ($game_slug === 'bubble-pop' && !$caption_data_complete) {
            $cycle_source_complete = false;
            continue;
        }
        foreach ($rows as $word) {
            $group = $use_progress ? $word['progress_status'] : 'new';
            if ($use_progress && $group !== 'studied' && $group !== 'mastered') {
                continue;
            }
            $bubble_eligible = $caption_data_complete && !isset($captioned[$word['id']]);
            if ($game_slug === 'bubble-pop' && !$bubble_eligible) {
                continue;
            }
            $bubble_count += (int) $bubble_eligible;
            if ($picture_starter_id && !in_array($picture_starter_id, $word['category_ids'], true)) {
                ++$outside_starter_count;
            }
            ++$count;
            if ($cycle_enabled && !isset($cycle_lookup[$word['id']])) {
                ++$cycle_remaining;
            }
            $has_mastered = $has_mastered || $group === 'mastered';
            $cid = $word['category_id'];
            // Keep a separate bounded window for each rank. A later page of
            // review words must survive even if the lesson already filled its cap.
            $group = 2 * ($word['game_priority'] ?? 0) + (int) ($group === 'studied');
            // Old candidates cannot fill a category's budget before its fresh words are considered.
            $recent_bucket = isset($recent_lookup[$word['id']]) ? 1 : 0;
            $retained = $retained_by_category[$recent_bucket][$group][$cid] ?? 0;
            if ($offline_category_ids === null && $retained >= $launch_word_cap) {
                continue;
            }
            $groups[$group][] = $word;
            $retained_by_category[$recent_bucket][$group][$cid] = $retained + 1;
        }
    }

    krsort($groups, SORT_NUMERIC);
    $selected = [];
    if (($game_slug === 'bubble-pop' || $cycle_enabled) && !$picture_starter_id && $offline_category_ids === null) {
        $candidates = array_merge(...array_values($groups));
        if ($cycle_enabled) {
            if ($cycle_source_complete && $ids_complete) {
                $selected = ll_tools_wordset_games_limit_bubble_cycle_words($candidates, $launch_word_cap, $cycle_lookup);
            }
        } else {
            $selected = ll_tools_wordset_games_limit_bubble_launch_words($candidates, $launch_word_cap, $recent_word_ids);
        }
    } else {
        foreach ($groups as $group) {
            if ($offline_category_ids === null) {
                $remaining = $launch_word_cap - count($selected);
                if ($remaining <= 0) { break; }
                $group = ll_tools_wordset_games_limit_launch_words($group, $remaining);
            }
            array_push($selected, ...$group);
        }
    }
    $source = $use_progress ? ($has_mastered ? 'studied_mastered' : 'studied') : 'starter';
    if ($game_lesson !== null) { $source = 'lesson'; }
    $plan = [
        'minimum_word_count' => ll_tools_wordset_games_min_word_count(),
        'pool_source' => $source . '_deferred_count',
        'source_complete' => $cycle_source_complete && $ids_complete && $caption_data_complete,
        'category_ids' => $category_ids,
        'categories' => $categories,
        'available_word_count' => $count,
        'bubble_available_word_count' => $share_bubble_count ? $bubble_count : null,
        'outside_starter_count' => $outside_starter_count,
        'launch_candidate_words' => $selected,
        'launch_candidate_word_ids' => array_column($selected, 'id'),
        'words' => [],
    ];
    if ($cycle_enabled) {
        $plan['bubble_cycle'] = [
            'remaining' => $cycle_remaining,
            'candidate_ids' => array_values(array_filter(array_column($selected, 'id'), static fn(int $id): bool => !isset($cycle_lookup[$id]))),
            'source_complete' => $cycle_source_complete && $ids_complete,
        ];
    }
    // Classroom courses can keep automatic play available after the first
    // answer. Only a complete online study read can switch to the starter.
    // Explicit lessons and starter-only reads never set $use_progress.
    $minimum = $plan['minimum_word_count'];
    if ($use_progress && !$picture_starter_id && $plan['source_complete']
        && in_array($game_slug, ['bubble-pop', 'space-shooter'], true)
        && ($count < $minimum || ($share_bubble_count && $bubble_count < $minimum))
        && ll_tools_wordset_games_allow_starter_top_up($wordset_id)) {
        if ($count < $minimum) {
            $starter = ll_tools_wordset_games_build_practice_deferred_count_pool(
                $wordset_id, $uid, $game_slug, $launch_word_cap,
                recent_word_ids: $recent_word_ids, cycle_word_ids: $cycle_word_ids, starter_only: true
            );
            if ($starter['source_complete'] && $starter['available_word_count'] >= $minimum) {
                return $starter;
            }
        }
        // Captioned pictures may make Shooter playable while Bubble still
        // needs its own eligibility check against the starter lesson.
        $plan['bubble_available_word_count'] = null;
    }
    return $plan;
}

function ll_tools_wordset_games_build_unscramble_deferred_count_pool(int $wordset_id, int $user_id = 0): array {
    $pool = ll_tools_wordset_games_build_practice_deferred_count_pool($wordset_id, $user_id, 'unscramble');
    return ll_tools_wordset_games_finalize_deferred_count_pool($pool, 'unscramble', ll_tools_wordset_games_unscramble_launch_word_cap());
}

function ll_tools_wordset_games_build_lineup_deferred_count_pool(int $wordset_id, int $user_id = 0): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $minimum_sequence_length = ll_tools_wordset_games_lineup_min_sequence_length();
    $source_complete = true;
    $source_operation = '';
    $visible_category_ids = ll_tools_wordset_games_visible_category_ids(
        $wordset_id,
        $uid,
        'line-up',
        $source_complete,
        $source_operation
    );
    $available_sequence_count = 0;

    $scope = ll_tools_wordset_games_progress_scope($wordset_id, $uid);
    foreach ($visible_category_ids as $category_id) {
        if (empty($scope['has_progress']) && $category_id !== (int) $scope['starter_category_id']) {
            continue;
        }
        $runtime_config = ll_tools_wordset_games_learner_lineup_config($wordset_id, $uid, $category_id, $minimum_sequence_length, $scope);
        if (array_key_exists('source_complete', $runtime_config) && empty($runtime_config['source_complete'])) {
            $source_complete = false;
            $source_operation = sanitize_key((string) ($runtime_config['source_operation'] ?? 'lineup_runtime_config'));
            break;
        }
        $ordered_word_ids = (array) ($runtime_config['word_ids'] ?? []);
        if (count($ordered_word_ids) >= $minimum_sequence_length) {
            $available_sequence_count++;
        }
    }

    if (!$source_complete) {
        $available_sequence_count = 0;
    }

    return [
        'minimum_word_count' => 1,
        'minimum_sequence_count' => 1,
        'minimum_sequence_length' => $minimum_sequence_length,
        'pool_source' => 'lineup_deferred_count',
        'category_ids' => $visible_category_ids,
        'enabled_category_count' => count($visible_category_ids),
        'available_sequence_count' => $available_sequence_count,
        'available_sequence_count_is_exact' => $source_complete,
        'invalid_sequence_count' => $source_complete
            ? max(0, count($visible_category_ids) - $available_sequence_count)
            : 0,
        'launch_sequence_cap' => ll_tools_wordset_games_lineup_launch_sequence_cap(),
        'launch_sequence_count' => min($available_sequence_count, ll_tools_wordset_games_lineup_launch_sequence_cap()),
        'sequence_word_cap' => ll_tools_wordset_games_lineup_launch_word_cap(),
        'sequences' => [],
        'words' => [],
        'source_complete' => $source_complete,
        'retryable' => !$source_complete,
        'source_operation' => $source_operation,
        'reason_code' => !$source_complete
            ? 'source_incomplete'
            : ($available_sequence_count > 0 ? '' : 'lineup_not_configured'),
    ];
}

function ll_tools_wordset_games_filter_visible_candidate_word_ids(array $word_ids, int $wordset_id, array $category_ids): array {
    $wordset_id = max(0, $wordset_id);
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    $category_ids = array_values(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    }));
    if ($wordset_id <= 0 || empty($word_ids) || empty($category_ids)) {
        return [];
    }

    $visible_lookup = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $query = new WP_Query([
            'post_type' => 'words',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'post__in' => $chunk,
            'no_found_rows' => true,
            'suppress_filters' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'tax_query' => [
                'relation' => 'AND',
                [
                    'taxonomy' => 'wordset',
                    'field' => 'term_id',
                    'terms' => [$wordset_id],
                ],
                [
                    'taxonomy' => 'word-category',
                    'field' => 'term_id',
                    'terms' => $category_ids,
                ],
            ],
        ]);

        foreach ((array) $query->posts as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id > 0) {
                $visible_lookup[$word_id] = true;
            }
        }
    }

    return ll_tools_child_profile_filter_word_ids(array_map('intval', array_keys($visible_lookup)));
}

function ll_tools_wordset_games_query_speaking_mastered_word_id_batch(
    int $wordset_id,
    int $user_id,
    array $category_ids,
    int $limit,
    int $offset = 0
): array {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $user_id = max(0, $user_id);
    $category_ids = array_values(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    }));
    $limit = max(1, min(500, $limit));
    $offset = max(0, $offset);
    if ($wordset_id <= 0 || $user_id <= 0 || empty($category_ids) || !function_exists('ll_tools_user_progress_table_names')) {
        return [
            'row_count' => 0,
            'word_ids' => [],
        ];
    }

    $tables = ll_tools_user_progress_table_names();
    $table = isset($tables['words']) ? (string) $tables['words'] : '';
    if ($table === '') {
        return [
            'row_count' => 0,
            'word_ids' => [],
        ];
    }

    $stage_threshold = function_exists('ll_tools_user_progress_mastered_stage_threshold')
        ? ll_tools_user_progress_mastered_stage_threshold()
        : 5;
    $clean_threshold = function_exists('ll_tools_user_progress_mastered_clean_threshold')
        ? ll_tools_user_progress_mastered_clean_threshold()
        : 3;
    $category_placeholders = implode(',', array_fill(0, count($category_ids), '%d'));

    $rows = $wpdb->get_results(
        $wpdb->prepare(
            "
            SELECT DISTINCT
                progress.word_id,
                progress.total_coverage,
                progress.correct_clean,
                progress.correct_after_retry,
                progress.current_correct_streak,
                progress.mastery_unlocked,
                progress.incorrect,
                progress.lapse_count,
                progress.stage,
                progress.practice_required_recording_types,
                progress.practice_correct_recording_types,
                progress.updated_at,
                word_post.post_date
            FROM {$table} progress
            INNER JOIN {$wpdb->posts} word_post
                ON word_post.ID = progress.word_id
               AND word_post.post_type = %s
               AND word_post.post_status = %s
            INNER JOIN {$wpdb->term_relationships} wordset_rel
                ON wordset_rel.object_id = word_post.ID
            INNER JOIN {$wpdb->term_taxonomy} wordset_tt
                ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
               AND wordset_tt.taxonomy = %s
               AND wordset_tt.term_id = %d
            INNER JOIN {$wpdb->term_relationships} category_rel
                ON category_rel.object_id = word_post.ID
            INNER JOIN {$wpdb->term_taxonomy} category_tt
                ON category_tt.term_taxonomy_id = category_rel.term_taxonomy_id
               AND category_tt.taxonomy = %s
               AND category_tt.term_id IN ({$category_placeholders})
            WHERE progress.user_id = %d
              AND progress.wordset_id = %d
              AND (progress.mastery_unlocked = 1 OR (progress.stage >= %d AND progress.correct_clean >= %d))
              AND (progress.total_coverage > 0 OR progress.correct_clean > 0 OR progress.correct_after_retry > 0 OR progress.incorrect > 0)
            ORDER BY progress.updated_at DESC, word_post.post_date DESC, progress.word_id DESC
            LIMIT %d OFFSET %d
            ",
            array_merge([
                'words',
                'publish',
                'wordset',
                $wordset_id,
                'word-category',
            ], $category_ids, [
                $user_id,
                $wordset_id,
                $stage_threshold,
                $clean_threshold,
                $limit,
                $offset,
            ])
        ),
        ARRAY_A
    );
    $row_count = count((array) $rows);
    if (empty($rows)) {
        return [
            'row_count' => 0,
            'word_ids' => [],
        ];
    }

    $mastered_ids = [];
    foreach ((array) $rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $word_id = isset($row['word_id']) ? (int) $row['word_id'] : 0;
        if ($word_id <= 0) {
            continue;
        }

        $row['practice_required_recording_types_json'] = (string) ($row['practice_required_recording_types'] ?? '');
        $row['practice_correct_recording_types_json'] = (string) ($row['practice_correct_recording_types'] ?? '');
        $status = function_exists('ll_tools_user_progress_word_status')
            ? ll_tools_user_progress_word_status($row)
            : (!empty($row['mastery_unlocked']) ? 'mastered' : 'studied');
        if ($status === 'mastered') {
            $mastered_ids[] = $word_id;
        }
    }

    return [
        'row_count' => $row_count,
        'word_ids' => array_values(array_unique(array_filter(array_map('intval', $mastered_ids), static function (int $word_id): bool {
            return $word_id > 0;
        }))),
    ];
}

function ll_tools_wordset_games_query_speaking_mastered_word_ids(int $wordset_id, int $user_id, array $category_ids, int $limit = 0, int $offset = 0): array {
    $limit = max(0, $limit);
    if ($limit > 0) {
        $batch = ll_tools_wordset_games_query_speaking_mastered_word_id_batch($wordset_id, $user_id, $category_ids, $limit, $offset);
        return isset($batch['word_ids']) && is_array($batch['word_ids']) ? $batch['word_ids'] : [];
    }

    $word_ids = [];
    $batch_size = 500;
    $current_offset = 0;
    while (true) {
        $batch = ll_tools_wordset_games_query_speaking_mastered_word_id_batch(
            $wordset_id,
            $user_id,
            $category_ids,
            $batch_size,
            $current_offset
        );
        $row_count = max(0, (int) ($batch['row_count'] ?? 0));
        $batch_ids = isset($batch['word_ids']) && is_array($batch['word_ids']) ? $batch['word_ids'] : [];
        foreach ($batch_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id > 0) {
                $word_ids[$word_id] = $word_id;
            }
        }

        if ($row_count < $batch_size) {
            break;
        }
        $current_offset += $batch_size;
    }

    return array_values($word_ids);
}

function ll_tools_wordset_games_speaking_text_overflow_regex(int $max_word_count): string {
    $max_word_count = max(1, $max_word_count);
    return '([^[:space:][:punct:]]+[[:space:][:punct:]]+){' . $max_word_count . '}[^[:space:][:punct:]]+';
}

function ll_tools_wordset_games_build_speaking_eligible_sql_parts(
    int $wordset_id,
    int $user_id,
    array $category_ids,
    string $target_field
): array {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $user_id = max(0, $user_id);
    $category_ids = array_values(array_unique(array_filter(array_map('intval', $category_ids), static function (int $id): bool {
        return $id > 0;
    })));
    if ($wordset_id <= 0 || $user_id <= 0 || empty($category_ids) || !function_exists('ll_tools_user_progress_table_names')) {
        return [
            'sql' => '',
            'params' => [],
        ];
    }

    $tables = ll_tools_user_progress_table_names();
    $table = isset($tables['words']) ? (string) $tables['words'] : '';
    if ($table === '') {
        return [
            'sql' => '',
            'params' => [],
        ];
    }

    $target_field = function_exists('ll_tools_sanitize_wordset_speaking_game_target')
        ? ll_tools_sanitize_wordset_speaking_game_target($target_field)
        : sanitize_key($target_field);
    $duration_meta_key = ll_tools_wordset_games_get_audio_duration_cache_meta_key();
    $isolation_term = get_term_by('slug', 'isolation', 'recording_type');
    $isolation_ttid = ($isolation_term instanceof WP_Term) ? (int) $isolation_term->term_taxonomy_id : 0;
    $category_placeholders = implode(',', array_fill(0, count($category_ids), '%d'));
    $target_sql = $target_field === 'recording_ipa'
        ? "AND TRIM(COALESCE(ipa_meta.meta_value, '')) <> ''"
        : "AND TRIM(COALESCE(text_meta.meta_value, '')) <> ''
           AND TRIM(COALESCE(text_meta.meta_value, '')) NOT REGEXP %s";
    $target_params = $target_field === 'recording_ipa'
        ? []
        : [ll_tools_wordset_games_speaking_text_overflow_regex(ll_tools_wordset_games_speaking_isolation_max_word_count())];

    $sql = "
        FROM {$table} progress
        INNER JOIN {$wpdb->posts} word_post
            ON word_post.ID = progress.word_id
           AND word_post.post_type = %s
           AND word_post.post_status = %s
        INNER JOIN {$wpdb->term_relationships} wordset_rel
            ON wordset_rel.object_id = word_post.ID
        INNER JOIN {$wpdb->term_taxonomy} wordset_tt
            ON wordset_tt.term_taxonomy_id = wordset_rel.term_taxonomy_id
           AND wordset_tt.taxonomy = %s
           AND wordset_tt.term_id = %d
        INNER JOIN {$wpdb->term_relationships} category_rel
            ON category_rel.object_id = word_post.ID
        INNER JOIN {$wpdb->term_taxonomy} category_tt
            ON category_tt.term_taxonomy_id = category_rel.term_taxonomy_id
           AND category_tt.taxonomy = %s
           AND category_tt.term_id IN ({$category_placeholders})
        WHERE progress.user_id = %d
          AND (progress.total_coverage > 0 OR progress.correct_clean > 0 OR progress.correct_after_retry > 0 OR progress.incorrect > 0)
          AND EXISTS (
              SELECT 1
              FROM {$wpdb->posts} audio_post
              LEFT JOIN {$wpdb->term_relationships} recording_type_rel
                  ON recording_type_rel.object_id = audio_post.ID
                 AND recording_type_rel.term_taxonomy_id = %d
              LEFT JOIN {$wpdb->postmeta} type_meta
                  ON type_meta.post_id = audio_post.ID
                 AND type_meta.meta_key = %s
              INNER JOIN {$wpdb->postmeta} path_meta
                  ON path_meta.post_id = audio_post.ID
                 AND path_meta.meta_key = %s
                 AND path_meta.meta_value <> ''
              LEFT JOIN {$wpdb->postmeta} text_meta
                  ON text_meta.post_id = audio_post.ID
                 AND text_meta.meta_key = %s
              LEFT JOIN {$wpdb->postmeta} ipa_meta
                  ON ipa_meta.post_id = audio_post.ID
                 AND ipa_meta.meta_key = %s
              LEFT JOIN {$wpdb->postmeta} duration_meta
                  ON duration_meta.post_id = audio_post.ID
                 AND duration_meta.meta_key = %s
              WHERE audio_post.post_parent = progress.word_id
                AND audio_post.post_type = %s
                AND audio_post.post_status = %s
                AND (recording_type_rel.object_id IS NOT NULL OR LOWER(TRIM(type_meta.meta_value)) = %s)
                AND (
                    duration_meta.meta_value IS NULL
                    OR duration_meta.meta_value = ''
                    OR CAST(duration_meta.meta_value AS DECIMAL(10,3)) <= %f
                )
                {$target_sql}
              LIMIT 1
          )
    ";

    $params = array_merge([
        'words',
        'publish',
        'wordset',
        $wordset_id,
        'word-category',
    ], $category_ids, [
        $user_id,
        $isolation_ttid,
        'recording_type',
        'audio_file_path',
        'recording_text',
        'recording_ipa',
        $duration_meta_key,
        'word_audio',
        'publish',
        'isolation',
        ll_tools_wordset_games_speaking_isolation_max_duration_seconds(),
    ], $target_params);

    return [
        'sql' => $sql,
        'params' => $params,
    ];
}

function ll_tools_wordset_games_count_speaking_eligible_word_ids(int $wordset_id, int $user_id, array $category_ids, string $target_field): int {
    global $wpdb;

    $parts = ll_tools_wordset_games_build_speaking_eligible_sql_parts($wordset_id, $user_id, $category_ids, $target_field);
    $sql = isset($parts['sql']) ? (string) $parts['sql'] : '';
    $params = isset($parts['params']) && is_array($parts['params']) ? $parts['params'] : [];
    if ($sql === '' || empty($params)) {
        return 0;
    }

    return max(0, (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT progress.word_id) {$sql}",
        $params
    )));
}

function ll_tools_wordset_games_speaking_can_use_sql_eligibility(string $target_field): bool {
    $target_field = function_exists('ll_tools_sanitize_wordset_speaking_game_target')
        ? ll_tools_sanitize_wordset_speaking_game_target($target_field)
        : sanitize_key($target_field);

    if ($target_field !== 'recording_ipa') {
        return false;
    }

    return !has_filter('ll_tools_user_progress_streak_difficulty_relief');
}

function ll_tools_wordset_games_has_ambiguous_speaking_mastery_rows(int $wordset_id, int $user_id): bool {
    global $wpdb;

    $wordset_id = max(0, $wordset_id);
    $user_id = max(0, $user_id);
    if ($wordset_id <= 0 || $user_id <= 0 || !function_exists('ll_tools_user_progress_table_names')) {
        return false;
    }

    $tables = ll_tools_user_progress_table_names();
    $table = isset($tables['words']) ? (string) $tables['words'] : '';
    if ($table === '') {
        return false;
    }

    $stage_threshold = function_exists('ll_tools_user_progress_mastered_stage_threshold')
        ? ll_tools_user_progress_mastered_stage_threshold()
        : 5;
    $clean_threshold = function_exists('ll_tools_user_progress_mastered_clean_threshold')
        ? ll_tools_user_progress_mastered_clean_threshold()
        : 3;

    $found = $wpdb->get_var($wpdb->prepare(
        "
        SELECT 1
        FROM {$table}
        WHERE user_id = %d
          AND wordset_id = %d
          AND mastery_unlocked = 0
          AND stage >= %d
          AND correct_clean >= %d
          AND (practice_required_recording_types IS NULL OR practice_required_recording_types = '')
          AND practice_correct_recording_types IS NOT NULL
          AND practice_correct_recording_types <> ''
        LIMIT 1
        ",
        $user_id,
        $wordset_id,
        $stage_threshold,
        $clean_threshold
    ));

    return $found !== null;
}

function ll_tools_wordset_games_query_speaking_eligible_word_ids(
    int $wordset_id,
    int $user_id,
    array $category_ids,
    string $target_field,
    int $limit = 0,
    int $offset = 0
): array {
    global $wpdb;

    $parts = ll_tools_wordset_games_build_speaking_eligible_sql_parts($wordset_id, $user_id, $category_ids, $target_field);
    $sql = isset($parts['sql']) ? (string) $parts['sql'] : '';
    $params = isset($parts['params']) && is_array($parts['params']) ? $parts['params'] : [];
    if ($sql === '' || empty($params)) {
        return [];
    }

    $limit = max(0, $limit);
    $offset = max(0, $offset);
    $limit_sql = '';
    if ($limit > 0) {
        $limit_sql = ' LIMIT %d OFFSET %d';
        $params[] = $limit;
        $params[] = $offset;
    }

    $rows = $wpdb->get_col($wpdb->prepare(
        "
        SELECT DISTINCT progress.word_id
        {$sql}
        ORDER BY progress.updated_at DESC, word_post.post_date DESC, progress.word_id DESC
        {$limit_sql}
        ",
        $params
    ));

    return array_values(array_unique(array_filter(array_map('intval', (array) $rows), static function (int $word_id): bool {
        return $word_id > 0;
    })));
}

function ll_tools_wordset_games_filter_supported_image_word_ids(array $word_ids): array {
    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    if (!function_exists('ll_tools_get_word_effective_image_presence_map')) {
        return $word_ids;
    }

    $has_image_by_word = ll_tools_get_word_effective_image_presence_map($word_ids);
    $supported_image_word_lookup = ll_tools_wordset_games_supported_image_word_lookup($word_ids, $has_image_by_word);

    return array_values(array_filter($word_ids, static function (int $word_id) use ($supported_image_word_lookup): bool {
        return !empty($supported_image_word_lookup[$word_id]);
    }));
}

/** Return eligible IDs in stable mastered-first order, using the same statuses as the study page. */
function ll_tools_wordset_games_speaking_statuses(int $uid, array $ids, bool $has_progress, ?bool &$complete = null, ?array &$rows = null): array {
    $complete = true;
    $rows = [];
    if (!$has_progress) {
        return array_fill_keys($ids, 'new');
    }
    $rows = ll_tools_get_user_word_progress_summary_rows($uid, $ids, $complete);
    $mastered = [];
    $studied = [];
    foreach ($ids as $id) {
        $status = ll_tools_user_progress_word_status($rows[$id] ?? []);
        if ($status === 'mastered') {
            $mastered[$id] = $status;
        } elseif ($status === 'studied') {
            $studied[$id] = $status;
        }
    }
    return $mastered + $studied;
}

/** Preserve the original order for equal ranks and statuses, including curated ZIPA cards. */
function ll_tools_wordset_games_compare_speaking_candidates(array $a, array $b): int {
    return ($b['game_priority'] <=> $a['game_priority'])
        ?: (($b['progress_status'] === 'mastered') <=> ($a['progress_status'] === 'mastered'));
}

/** Merge a compact page into the best eligible speaking IDs before loading media. */
function ll_tools_wordset_games_keep_speaking_candidates(
    int $uid, array $ids, bool $has_progress, array $category_ids, array $priorities, int $limit, array &$selected
): int {
    $statuses = ll_tools_wordset_games_speaking_statuses($uid, $ids, $has_progress, $complete, $rows);
    if (!$statuses || !$limit) { return count($statuses); }
    // Category membership only changes ranking for custom review intervals.
    $by_word = array_fill_keys(array_keys($statuses), []);
    if (!empty($priorities['days'])) {
        $categories = ll_tools_get_object_term_ids_map(array_keys($statuses), 'word-category');
        $visible = array_fill_keys($category_ids, true);
        foreach ($statuses as $id => $_) {
            $by_word[$id] = array_filter($categories[$id] ?? [], static fn($cid) => isset($visible[$cid]));
        }
    }
    $ranks = ll_tools_wordset_games_rank_batch($priorities, $rows, $by_word);
    foreach ($statuses as $id => $status) {
        $selected[$id] = ['id' => $id, 'progress_status' => $status, 'game_priority' => $ranks[$id] ?? 0];
    }
    uasort($selected, 'll_tools_wordset_games_compare_speaking_candidates');
    $selected = array_slice($selected, 0, $limit, true);
    return count($statuses);
}

function ll_tools_wordset_games_collect_speaking_eligible_word_ids(
    int $wordset_id, int $user_id, array $category_ids, string $target_field, bool $require_image,
    int $candidate_limit = 0
): array {
    $scope = ll_tools_wordset_games_progress_scope($wordset_id, $user_id);
    $has_progress = $scope['has_progress'];
    $candidate_limit = max(0, $candidate_limit);
    $empty = ['available_word_count' => 0, 'candidate_word_ids' => [], 'statuses' => []];
    if (!$category_ids || (!$has_progress && !in_array($scope['starter_category_id'], $category_ids, true))) {
        return $empty;
    }
    $sql_audio = $has_progress && ll_tools_wordset_games_speaking_can_use_sql_eligibility($target_field);
    if ($sql_audio && !$require_image && !$candidate_limit) {
        return array_merge($empty, ['available_word_count' => ll_tools_wordset_games_count_speaking_eligible_word_ids(
            $wordset_id, $user_id, $category_ids, $target_field
        )]);
    }

    $available = 0;
    $priorities = $candidate_limit ? ll_tools_wordset_games_priorities($wordset_id, $user_id, $category_ids) : [];
    $selected = [];
    $size = max(50, min(500, $candidate_limit ? $candidate_limit * 4 : 250));
    for ($offset = 0; ; $offset += $size) {
        if (!$has_progress) {
            $batch = ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, $scope['starter_category_id'], $size, $offset);
            $ids = $batch;
        } elseif ($sql_audio) {
            $batch = ll_tools_wordset_games_query_speaking_eligible_word_ids($wordset_id, $user_id, $category_ids, $target_field, $size, $offset);
            $ids = $batch;
        } else {
            $batch = ll_tools_wordset_games_query_progress_word_ids_for_wordset($wordset_id, $user_id, $size, $offset);
            $ids = ll_tools_wordset_games_filter_visible_candidate_word_ids($batch, $wordset_id, $category_ids);
        }
        if ($require_image) {
            $ids = ll_tools_wordset_games_filter_supported_image_word_ids($ids);
        }
        if (!$sql_audio) {
            $ids = ll_tools_wordset_games_word_ids_with_speaking_isolation_audio($ids, $target_field);
        }
        if ($sql_audio && !$candidate_limit) {
            $available += count($ids);
        } else {
            $available += ll_tools_wordset_games_keep_speaking_candidates(
                $user_id, $ids, $has_progress, $category_ids, $priorities, $candidate_limit, $selected
            );
        }
        if (count($batch) < $size) { break; }
    }
    return ['available_word_count' => $available, 'candidate_word_ids' => array_keys($selected),
        'statuses' => array_column($selected, 'progress_status', 'id'),
        'priorities' => array_column($selected, 'game_priority', 'id')];
}

function ll_tools_wordset_games_word_ids_with_speaking_isolation_audio(array $word_ids, string $target_field): array {
    global $wpdb;

    $word_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($word_ids)) {
        return [];
    }

    $target_field = function_exists('ll_tools_sanitize_wordset_speaking_game_target')
        ? ll_tools_sanitize_wordset_speaking_game_target($target_field)
        : sanitize_key($target_field);
    $duration_meta_key = ll_tools_wordset_games_get_audio_duration_cache_meta_key();
    $isolation_term = get_term_by('slug', 'isolation', 'recording_type');
    $isolation_ttid = ($isolation_term instanceof WP_Term) ? (int) $isolation_term->term_taxonomy_id : 0;

    $eligible_lookup = [];
    $checked_lookup = [];
    foreach (array_chunk($word_ids, 500) as $chunk) {
        $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
        $sql = $wpdb->prepare(
            "
            SELECT p.ID, p.post_parent, path.meta_value AS audio_path,
                   text_meta.meta_value AS recording_text,
                   ipa_meta.meta_value AS recording_ipa,
                   duration_meta.meta_value AS duration_seconds
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->term_relationships} tr
                ON tr.object_id = p.ID
               AND tr.term_taxonomy_id = %d
            LEFT JOIN {$wpdb->postmeta} type_meta
                ON type_meta.post_id = p.ID
               AND type_meta.meta_key = %s
            INNER JOIN {$wpdb->postmeta} path
                ON path.post_id = p.ID
               AND path.meta_key = %s
               AND path.meta_value <> ''
            LEFT JOIN {$wpdb->postmeta} text_meta
                ON text_meta.post_id = p.ID
               AND text_meta.meta_key = %s
            LEFT JOIN {$wpdb->postmeta} ipa_meta
                ON ipa_meta.post_id = p.ID
               AND ipa_meta.meta_key = %s
            LEFT JOIN {$wpdb->postmeta} duration_meta
                ON duration_meta.post_id = p.ID
               AND duration_meta.meta_key = %s
            WHERE p.post_type = %s
              AND p.post_status = %s
              AND (tr.object_id IS NOT NULL OR LOWER(TRIM(type_meta.meta_value)) = %s)
              AND p.post_parent IN ({$placeholders})
            ORDER BY p.post_parent ASC, p.post_date DESC, p.ID DESC
            ",
            array_merge([
                $isolation_ttid,
                'recording_type',
                'audio_file_path',
                'recording_text',
                'recording_ipa',
                $duration_meta_key,
                'word_audio',
                'publish',
                'isolation',
            ], $chunk)
        );
        $rows = $wpdb->get_results($sql, ARRAY_A);
        foreach ((array) $rows as $row) {
            $word_id = isset($row['post_parent']) ? (int) $row['post_parent'] : 0;
            if ($word_id <= 0 || isset($checked_lookup[$word_id])) {
                continue;
            }

            $recording_text = trim((string) ($row['recording_text'] ?? ''));
            if ($recording_text !== '' && function_exists('ll_tools_trim_isolation_transcript')) {
                $recording_text = ll_tools_trim_isolation_transcript($recording_text);
            }
            $recording_ipa = trim((string) ($row['recording_ipa'] ?? ''));

            if (
                $target_field !== 'recording_ipa'
                && $recording_text !== ''
                && ll_tools_wordset_games_count_isolation_words($recording_text) > ll_tools_wordset_games_speaking_isolation_max_word_count()
            ) {
                continue;
            }

            $duration = isset($row['duration_seconds']) && is_numeric($row['duration_seconds'])
                ? (float) $row['duration_seconds']
                : null;
            if ($duration !== null && $duration > ll_tools_wordset_games_speaking_isolation_max_duration_seconds()) {
                continue;
            }

            $checked_lookup[$word_id] = true;
            if ($target_field === 'recording_ipa' && $recording_ipa === '') {
                continue;
            }
            if ($target_field === 'recording_text' && $recording_text === '') {
                continue;
            }

            $eligible_lookup[$word_id] = true;
        }
    }

    return array_values(array_map('intval', array_keys($eligible_lookup)));
}

function ll_tools_wordset_games_build_speaking_deferred_count_pool(
    int $wordset_id,
    int $user_id = 0,
    string $game_slug = 'speaking-practice',
    bool $require_image = false,
    int $launch_word_cap = 0
): array {
    $wordset_id = max(0, $wordset_id);
    $uid = (int) ($user_id ?: get_current_user_id());
    $minimum_word_count = ll_tools_wordset_games_min_word_count();
    $disabled = [
        'minimum_word_count' => $minimum_word_count,
        'pool_source' => 'speaking_deferred_count',
        'category_ids' => [],
        'available_word_count' => 0,
        'words' => [],
        'target_field' => '',
        'target_label' => '',
        'enabled' => false,
        'reason_code' => 'invalid_wordset',
        'provider' => '',
        'provider_label' => '',
        'service_enabled' => false,
        'local_endpoint' => '',
    ];
    if ($wordset_id <= 0) {
        return $disabled;
    }

    $config = function_exists('ll_tools_get_wordset_speaking_game_config')
        ? ll_tools_get_wordset_speaking_game_config([$wordset_id], true)
        : [
            'enabled' => false,
            'provider' => '',
            'provider_label' => '',
            'uses_local_browser' => false,
            'local_endpoint' => '',
            'service_enabled' => false,
            'target' => 'recording_text',
            'target_label' => __('Written text', 'll-tools-text-domain'),
        ];
    $target_field = function_exists('ll_tools_sanitize_wordset_speaking_game_target')
        ? ll_tools_sanitize_wordset_speaking_game_target((string) ($config['target'] ?? 'recording_text'))
        : sanitize_key((string) ($config['target'] ?? 'recording_text'));
    $target_label = (string) ($config['target_label'] ?? __('Written text', 'll-tools-text-domain'));
    $base = array_merge($disabled, [
        'target_field' => $target_field,
        'target_label' => $target_label,
        'provider' => (string) ($config['provider'] ?? ''),
        'provider_label' => (string) ($config['provider_label'] ?? ''),
        'service_enabled' => !empty($config['service_enabled']),
        'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($config['provider'] ?? ''), (string) ($config['local_endpoint'] ?? '')),
    ]);

    if (function_exists('ll_tools_user_can_access_wordset_speaking_games') && !ll_tools_user_can_access_wordset_speaking_games($wordset_id, $uid)) {
        $base['pool_source'] = 'access_restricted';
        $base['reason_code'] = 'speaking_access_restricted';
        return $base;
    }
    if (empty($config['enabled'])) {
        $base['pool_source'] = 'stt_disabled';
        $base['reason_code'] = 'stt_not_enabled';
        return $base;
    }
    if (empty($config['service_enabled'])) {
        $base['pool_source'] = 'speaking_service_disabled';
        $base['enabled'] = true;
        $base['reason_code'] = 'speaking_service_unavailable';
        return $base;
    }

    $visible_category_ids = ll_tools_wordset_games_visible_category_ids($wordset_id, $uid, $game_slug);
    $candidate_limit = $launch_word_cap > 0 ? max($minimum_word_count, $launch_word_cap) : 0;
    $eligible_pool = ll_tools_wordset_games_collect_speaking_eligible_word_ids(
        $wordset_id,
        $uid,
        $visible_category_ids,
        $target_field,
        $require_image,
        $candidate_limit
    );
    $available_count = max(0, (int) ($eligible_pool['available_word_count'] ?? 0));
    $candidate_ids = isset($eligible_pool['candidate_word_ids']) && is_array($eligible_pool['candidate_word_ids'])
        ? array_values(array_filter(array_map('intval', $eligible_pool['candidate_word_ids']), static function (int $word_id): bool {
            return $word_id > 0;
        }))
        : [];
    $launch_candidate_words = [];
    $launch_candidate_word_ids = [];
    if ($launch_word_cap > 0 && !empty($candidate_ids)) {
        $word_category_ids_map = function_exists('ll_tools_get_object_term_ids_map')
            ? ll_tools_get_object_term_ids_map($candidate_ids, 'word-category')
            : [];
        $visible_category_lookup = array_fill_keys($visible_category_ids, true);
        $candidate_words = [];
        foreach ($candidate_ids as $word_id) {
            $word_id = (int) $word_id;
            if ($word_id <= 0) {
                continue;
            }

            $raw_category_ids = isset($word_category_ids_map[$word_id]) && is_array($word_category_ids_map[$word_id])
                ? $word_category_ids_map[$word_id]
                : wp_get_object_terms($word_id, 'word-category', ['fields' => 'ids']);
            if (is_wp_error($raw_category_ids)) {
                $raw_category_ids = [];
            }
            $word_category_ids = array_values(array_filter(array_map('intval', (array) $raw_category_ids), static function (int $category_id) use ($visible_category_lookup): bool {
                return $category_id > 0 && !empty($visible_category_lookup[$category_id]);
            }));
            if (empty($word_category_ids)) {
                continue;
            }

            $candidate_words[] = [
                'id' => $word_id,
                'category_id' => (int) reset($word_category_ids),
                'category_ids' => $word_category_ids,
                'progress_status' => $eligible_pool['statuses'][$word_id],
                'game_priority' => $eligible_pool['priorities'][$word_id] ?? 0,
            ];
        }

        $launch_candidate_words = ll_tools_wordset_games_limit_launch_words($candidate_words, $launch_word_cap);
        $launch_candidate_word_ids = array_values(array_filter(array_map(static function ($word): int {
            return is_array($word) ? (int) ($word['id'] ?? 0) : 0;
        }, $launch_candidate_words), static function (int $word_id): bool {
            return $word_id > 0;
        }));
    }

    return array_merge($base, [
        'pool_source' => $require_image ? 'speaking_stack_deferred_count' : 'speaking_deferred_count',
        'category_ids' => $visible_category_ids,
        'available_word_count' => $available_count,
        'launch_candidate_words' => $launch_candidate_words,
        'launch_candidate_word_ids' => $launch_candidate_word_ids,
        'enabled' => true,
        'launchable' => $available_count >= $minimum_word_count,
        'reason_code' => $available_count >= $minimum_word_count ? '' : 'not_enough_words',
    ]);
}

function ll_tools_wordset_games_defer_catalog_entry_payload(array $entry, bool $include_payload): array {
    if ($include_payload) {
        return $entry;
    }

    $entry['payload_deferred'] = true;
    if (array_key_exists('words', $entry)) {
        $entry['words'] = [];
    }
    if (array_key_exists('sequences', $entry)) {
        $entry['sequences'] = [];
    }

    return $entry;
}

function ll_tools_wordset_games_bubble_catalog_entry(array $card, array $pool, bool $include_payload): array {
    $minimum = (int) ($pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
    $available = (int) ($pool['available_word_count'] ?? 0);
    return ll_tools_wordset_games_defer_catalog_entry_payload($card + [
        'minimum_word_count' => $minimum,
        'available_word_count' => $available,
        'launch_word_cap' => (int) ($pool['launch_word_cap'] ?? ll_tools_wordset_games_bubble_pop_launch_word_cap()),
        'launch_word_count' => (int) ($pool['launch_word_count'] ?? 0),
        'launchable' => !empty($pool['launchable']),
        'reason_code' => $available >= $minimum ? '' : 'not_enough_words',
        'category_ids' => $pool['category_ids'] ?? [],
        'words' => $pool['words'] ?? [],
    ], $include_payload);
}

/** Share the bounded Bingöl starter window, before each game's own media checks.
 * An empty window leaves custom starters to the caller. Null means a failed read.
 */
function ll_tools_wordset_games_bingol_first_level_window(int $wordset_id, int $uid): ?array {
    global $wpdb;
    $wpdb->last_error = '';
    $configured = get_term_meta($wordset_id, 'll_tools_games_starter_category_id', true);
    if ($wpdb->last_error !== '') { return null; }
    if ($configured !== '' || apply_filters('ll_tools_wordset_games_starter_lesson_name', 'Hayvanlar 1', $wordset_id) !== 'Hayvanlar 1') {
        return [];
    }
    $visible = ll_tools_wordset_games_visible_categories($wordset_id, $uid, 'bubble-pop', $complete);
    if (!$complete) { return null; }
    if (!$visible) { return []; }
    $groups = ll_tools_wordset_curriculum_groups($wordset_id, array_column($visible, 'id'));
    if (is_wp_error($groups)) { return null; }
    if (empty($groups['levels'][1])) { return []; }

    // Rotate oversized lesson and word windows daily so a cap never permanently
    // hides later entries. The catalog and launch share this same bounded sample.
    $day = intdiv(time(), DAY_IN_SECONDS);
    $category_ids = $groups['levels'][1];
    $lesson_count = count($category_ids);
    $first = $day * min(24, $lesson_count);
    if ($lesson_count > 24) {
        $start = $first % $lesson_count;
        $category_ids = array_slice(array_merge($category_ids, $category_ids), $start, 24);
    }
    $limit = intdiv(480, count($category_ids));
    $ids = [];
    foreach ($category_ids as $position => $cid) {
        $category = get_term($cid, 'word-category');
        if (!$category instanceof WP_Term) { return null; }
        $offset = 0;
        if ($category->count > $limit) {
            $size = ll_tools_get_category_published_word_count($category, [$wordset_id]);
            $visit = intdiv($first + $position, $lesson_count);
            $window = ($visit + $cid) % max(1, (int) ceil($size / $limit));
            $offset = min($window * $limit, max(0, $size - $limit));
        }
        $batch = ll_tools_wordset_games_query_word_ids_for_category_batch($wordset_id, $cid, $limit, $offset, $complete);
        if (!$complete) { return null; }
        foreach ($batch as $id) { $ids[$id] = $id; }
    }
    return ['ids' => array_values($ids), 'category_ids' => $category_ids, 'visible' => $visible];
}

function ll_tools_wordset_games_frog_first_level_pool(int $wordset_id, int $uid, bool $include_payload): ?array {
    $term = get_term($wordset_id, 'wordset');
    if (!$term instanceof WP_Term || !ll_tools_is_bingol_game_wordset($term)) { return null; }
    $window = ll_tools_wordset_games_bingol_first_level_window($wordset_id, $uid);
    if (!$window) { return null; }
    $category_ids = $window['category_ids'];
    $visible = $window['visible'];
    $priorities = $include_payload ? ll_tools_wordset_games_priorities($wordset_id, $uid, $category_ids) : [];
    $rows = ll_tools_wordset_games_collect_practice_candidate_rows_for_word_ids($window['ids'], $uid, $category_ids, $complete, $priorities);
    if (!$complete || !$rows) { return null; }
    $captioned = ll_tools_wordset_games_bubble_captioned_words(array_column($rows, 'id'), $wordset_id, $complete);
    if (!$complete) { return null; }
    $rows = array_values(array_filter($rows, static fn(array $row): bool => !isset($captioned[$row['id']])));
    $cap = ll_tools_wordset_games_bubble_pop_launch_word_cap();
    $plan = [
        'pool_source' => 'starter_level_one_deferred_count',
        'source_complete' => true,
        'category_ids' => $category_ids,
        'minimum_word_count' => ll_tools_wordset_games_min_word_count(),
        'available_word_count' => count($rows),
    ];
    if (!$include_payload) {
        return ll_tools_wordset_games_finalize_deferred_count_pool($plan, 'bubble-pop', $cap);
    }
    $plan['categories'] = array_values(array_intersect_key(array_column($visible, null, 'id'), array_flip($category_ids)));
    shuffle($rows);
    if ($priorities) {
        usort($rows, static fn($a, $b) => $b['game_priority'] <=> $a['game_priority']);
    }
    $plan['launch_candidate_words'] = array_slice($rows, 0, $cap);
    return ll_tools_wordset_games_hydrate_practice_plan($wordset_id, $uid, 'bubble-pop', $cap, $plan);
}

/** A child can have study history before learning enough pictured words for a round.
 * Reuse the course starter with the child's own game, word and category restrictions.
 * Never change pools on an incomplete progress read or modify Bubble Pop's cycle.
 */
function ll_tools_wordset_games_frog_pool(int $wordset_id, int $user_id, array $pool, bool $include_payload): array {
    $uid = $user_id ?: get_current_user_id();
    if (empty($pool['source_complete'])) { return $pool; }
    $starter_pool = str_starts_with($pool['pool_source'], 'starter');
    $child_fallback = empty($pool['launchable']) && str_starts_with($pool['pool_source'], 'studied')
        && ll_tools_child_profile_age_range($uid) !== '';
    if (!$starter_pool && !$child_fallback) { return $pool; }
    $level = ll_tools_wordset_games_frog_first_level_pool($wordset_id, $uid, $include_payload);
    if (!empty($level['launchable'])) { return $level; }
    if (!$child_fallback) {
        return $pool;
    }
    $starter = $include_payload
        ? ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $uid, 'bubble-pop', starter_only: true)
        : ll_tools_wordset_games_finalize_deferred_count_pool(
            ll_tools_wordset_games_build_practice_deferred_count_pool($wordset_id, $uid, 'bubble-pop', starter_only: true),
            'bubble-pop', ll_tools_wordset_games_bubble_pop_launch_word_cap()
        );
    return !empty($starter['source_complete']) && !empty($starter['launchable']) ? $starter : $pool;
}

/** Share one caption-free plan between the two games. Only use the starter
 * after a complete read, including when too few studied pictures are ready.
 */
function ll_tools_wordset_games_picture_pool(int $wordset_id, int $uid, int $starter, bool $payload): array {
    $cap = ll_tools_wordset_games_bubble_pop_launch_word_cap();
    $plan = ll_tools_wordset_games_build_practice_deferred_count_pool(
        $wordset_id, $uid, 'bubble-pop', $payload ? $cap : 0, picture_starter_id: $starter
    );
    if ($plan['source_complete'] && str_starts_with($plan['pool_source'], 'studied')
        && $plan['available_word_count'] < $plan['minimum_word_count']) {
        $studied = $plan;
        $plan = ll_tools_wordset_games_build_practice_deferred_count_pool(
            $wordset_id, $uid, 'bubble-pop', $payload ? $cap : 0, starter_only: true, picture_starter_id: $starter
        );
        // Keep a small number of eligible targets from other lessons. Fill the
        // rest with starter pictures and count shared words only once.
        if ($studied['outside_starter_count'] && $plan['category_ids']) {
            $plan['available_word_count'] += $studied['outside_starter_count'];
            if ($payload) {
                $extra = array_filter($studied['launch_candidate_words'],
                    static fn($word) => !in_array($starter, $word['category_ids'], true));
                $rows = array_merge($extra, $plan['launch_candidate_words']);
                usort($rows, static fn($a, $b) => $b['game_priority'] <=> $a['game_priority']);
                $plan['launch_candidate_words'] = array_slice($rows, 0, $cap);
                $plan['categories'] = $studied['categories'];
                $plan['category_ids'] = array_values(array_unique(array_column($plan['launch_candidate_words'], 'category_id')));
            }
        }
    }
    if (!$plan['source_complete']) {
        $plan['available_word_count'] = 0;
        $plan['launch_candidate_words'] = [];
    }
    return $payload
        ? ll_tools_wordset_games_hydrate_practice_plan($wordset_id, $uid, 'bubble-pop', $cap, $plan)
        : ll_tools_wordset_games_finalize_deferred_count_pool($plan, 'bubble-pop', $cap);
}

/** Picture games share the same media and conflict checks. */
function ll_tools_wordset_games_picture_catalog_entries(
    array $cards, array $pool, bool $include_payload, bool $online, int $wordset_id, int $user_id
): array {
    $entries = ['bubble-pop' => ll_tools_wordset_games_bubble_catalog_entry($cards['bubble-pop'], $pool, $include_payload)];
    if ($online) {
        $starter = ll_tools_wordset_games_picture_starter($wordset_id);
        $frog = $starter
            ? ll_tools_wordset_games_picture_pool($wordset_id, $user_id, $starter, $include_payload)
            : ll_tools_wordset_games_frog_pool($wordset_id, $user_id, $pool, $include_payload);
        $entries['frog-pond'] = ll_tools_wordset_games_bubble_catalog_entry($cards['frog-pond'], $frog, $include_payload);
        $bingol = ll_tools_bingol_picture_game_term($wordset_id);
        if ($bingol) {
            $entries += ll_tools_bingol_picture_game_entries($bingol, $user_id, $cards, $include_payload);
        } elseif ($course = ll_tools_course_picture_game_term($wordset_id)) {
            if ($starter && isset($cards['dragon-hatchery'])) {
                $entries['dragon-hatchery'] = ll_tools_wordset_games_bubble_catalog_entry($cards['dragon-hatchery'], $frog, $include_payload);
            }
            if (isset($cards['hungry-monsters'])) {
                $entries += ll_tools_bingol_picture_game_entries(
                    $course, $user_id, ['hungry-monsters' => $cards['hungry-monsters']], $include_payload
                );
            }
            // Rush fetches its own paged deck. Bootstrap only confirms a viable opening.
            if (!$include_payload && isset($cards['word-rush']) && ll_tools_word_rush_has_starter($course)) {
                $entries['word-rush'] = $cards['word-rush'] + ['launchable' => true, 'payload_deferred' => true, 'words' => []];
            }
        }
    }
    return $entries;
}

function ll_tools_wordset_games_build_catalog(
    int $wordset_id,
    int $user_id = 0,
    bool $include_payload = true,
    ?array $offline_category_ids = null,
    bool $include_native_speaking = true
): array {
    $cards = ll_tools_wordset_games_shell_catalog($include_native_speaking, $user_id ?: get_current_user_id(), $wordset_id);
    $catalog = [];
    if (!isset($cards['space-shooter'])) {
        $bubble_pop = $include_payload
            ? ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $user_id, 'bubble-pop', $offline_category_ids)
            : ll_tools_wordset_games_finalize_deferred_count_pool(
                ll_tools_wordset_games_build_practice_deferred_count_pool($wordset_id, $user_id, 'bubble-pop'),
                'bubble-pop', ll_tools_wordset_games_bubble_pop_launch_word_cap()
            );
        return ll_tools_wordset_games_picture_catalog_entries($cards, $bubble_pop, $include_payload, $offline_category_ids === null, $wordset_id, $user_id);
    }
    if ($include_payload) {
        $space_shooter = ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $user_id, 'space-shooter', $offline_category_ids);
        $bubble_pop = ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $user_id, 'bubble-pop', $offline_category_ids);
    } else {
        $bubble_category_ids = ll_tools_wordset_games_visible_category_ids($wordset_id, $user_id, 'bubble-pop');
        $space_source_pool = ll_tools_wordset_games_build_practice_deferred_count_pool(
            $wordset_id, $user_id, 'space-shooter', bubble_count_category_ids: $bubble_category_ids
        );
        $space_shooter = ll_tools_wordset_games_finalize_deferred_count_pool(
            $space_source_pool,
            'space-shooter',
            ll_tools_wordset_games_space_shooter_launch_word_cap()
        );

        $bubble_count = $space_source_pool['bubble_available_word_count'];
        $bubble_source_pool = $bubble_count !== null
            ? array_replace($space_source_pool, ['available_word_count' => $bubble_count])
            : ll_tools_wordset_games_build_practice_deferred_count_pool($wordset_id, $user_id, 'bubble-pop');
        $bubble_pop = ll_tools_wordset_games_finalize_deferred_count_pool(
            $bubble_source_pool,
            'bubble-pop',
            ll_tools_wordset_games_bubble_pop_launch_word_cap()
        );
    }
    $minimum = (int) ($space_shooter['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
    $available = (int) ($space_shooter['available_word_count'] ?? 0);

    $catalog['space-shooter'] = ll_tools_wordset_games_defer_catalog_entry_payload($cards['space-shooter'] + [
        'minimum_word_count' => $minimum,
        'available_word_count' => $available,
        'launch_word_cap' => (int) ($space_shooter['launch_word_cap'] ?? ll_tools_wordset_games_space_shooter_launch_word_cap()),
        'launch_word_count' => (int) ($space_shooter['launch_word_count'] ?? 0),
        'launchable' => !empty($space_shooter['launchable']),
        'reason_code' => $available >= $minimum ? '' : 'not_enough_words',
        'category_ids' => isset($space_shooter['category_ids']) && is_array($space_shooter['category_ids']) ? $space_shooter['category_ids'] : [],
        'words' => isset($space_shooter['words']) && is_array($space_shooter['words']) ? $space_shooter['words'] : [],
    ], $include_payload);

    $catalog += ll_tools_wordset_games_picture_catalog_entries($cards, $bubble_pop, $include_payload, $offline_category_ids === null, $wordset_id, $user_id);

    $unscramble_pool = $include_payload
        ? ll_tools_wordset_games_build_unscramble_pool($wordset_id, $user_id, $offline_category_ids)
        : ll_tools_wordset_games_build_unscramble_deferred_count_pool($wordset_id, $user_id);
    $unscramble_minimum = (int) ($unscramble_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
    $unscramble_available = (int) ($unscramble_pool['available_word_count'] ?? 0);
    if ($unscramble_available > 0) {
        $catalog['unscramble'] = ll_tools_wordset_games_defer_catalog_entry_payload($cards['unscramble'] + [
            'minimum_word_count' => $unscramble_minimum,
            'available_word_count' => $unscramble_available,
            'minimum_tile_count' => ll_tools_wordset_games_unscramble_min_tile_count(),
            'maximum_tile_count' => ll_tools_wordset_games_unscramble_max_tile_count(),
            'maximum_unit_count' => ll_tools_wordset_games_unscramble_max_unit_count(),
            'launch_word_cap' => (int) ($unscramble_pool['launch_word_cap'] ?? ll_tools_wordset_games_unscramble_launch_word_cap()),
            'launch_word_count' => (int) ($unscramble_pool['launch_word_count'] ?? 0),
            'launchable' => $unscramble_available >= $unscramble_minimum,
            'reason_code' => $unscramble_available >= $unscramble_minimum ? '' : 'not_enough_words',
            'category_ids' => isset($unscramble_pool['category_ids']) && is_array($unscramble_pool['category_ids']) ? $unscramble_pool['category_ids'] : [],
            'words' => isset($unscramble_pool['words']) && is_array($unscramble_pool['words']) ? $unscramble_pool['words'] : [],
        ], $include_payload);
    }

    $lineup_pool = $include_payload
        ? ll_tools_wordset_games_build_lineup_pool($wordset_id, $user_id, $offline_category_ids)
        : ll_tools_wordset_games_build_lineup_deferred_count_pool($wordset_id, $user_id);
    $lineup_enabled_category_count = (int) ($lineup_pool['enabled_category_count'] ?? 0);
    $lineup_available_sequence_count = (int) ($lineup_pool['available_sequence_count'] ?? 0);
    $lineup_source_complete = !array_key_exists('source_complete', $lineup_pool)
        || !empty($lineup_pool['source_complete']);
    if (!$lineup_source_complete || $lineup_enabled_category_count > 0 || $lineup_available_sequence_count > 0) {
        $catalog['line-up'] = ll_tools_wordset_games_defer_catalog_entry_payload($cards['line-up'] + [
            'minimum_word_count' => 1,
            'minimum_sequence_count' => 1,
            'minimum_sequence_length' => (int) ($lineup_pool['minimum_sequence_length'] ?? ll_tools_wordset_games_lineup_min_sequence_length()),
            'available_word_count' => $lineup_available_sequence_count,
            'available_sequence_count' => $lineup_available_sequence_count,
            'available_sequence_count_is_exact' => $lineup_source_complete
                && !empty($lineup_pool['available_sequence_count_is_exact']),
            'enabled_category_count' => $lineup_enabled_category_count,
            'launch_word_cap' => (int) ($lineup_pool['launch_sequence_cap'] ?? ll_tools_wordset_games_lineup_launch_sequence_cap()),
            'launch_sequence_cap' => (int) ($lineup_pool['launch_sequence_cap'] ?? ll_tools_wordset_games_lineup_launch_sequence_cap()),
            'launch_word_count' => (int) ($lineup_pool['launch_sequence_count'] ?? 0),
            'launch_sequence_count' => (int) ($lineup_pool['launch_sequence_count'] ?? 0),
            'sequence_word_cap' => (int) ($lineup_pool['sequence_word_cap'] ?? ll_tools_wordset_games_lineup_launch_word_cap()),
            'launchable' => $lineup_source_complete && $lineup_available_sequence_count > 0,
            'source_complete' => $lineup_source_complete,
            'retryable' => !$lineup_source_complete && !empty($lineup_pool['retryable']),
            'source_operation' => sanitize_key((string) ($lineup_pool['source_operation'] ?? '')),
            'reason_code' => $lineup_source_complete && $lineup_available_sequence_count > 0
                ? ''
                : (string) ($lineup_pool['reason_code'] ?? 'lineup_not_configured'),
            'category_ids' => isset($lineup_pool['category_ids']) && is_array($lineup_pool['category_ids']) ? $lineup_pool['category_ids'] : [],
            'sequences' => isset($lineup_pool['sequences']) && is_array($lineup_pool['sequences']) ? $lineup_pool['sequences'] : [],
        ], $include_payload);
    }

    // Hosted speaking requires an authenticated learner. The optional public ZIPA catalog is loaded separately.
    if (!$include_native_speaking || $offline_category_ids !== null || ($user_id <= 0 && !is_user_logged_in())) {
        return $catalog;
    }

    $speaking_stack_pool = $include_payload
        ? ll_tools_wordset_games_build_speaking_launch_pool($wordset_id, $user_id, 'speaking-stack', true)
        : ll_tools_wordset_games_build_speaking_deferred_count_pool($wordset_id, $user_id, 'speaking-stack', true);
    $speaking_stack_minimum = (int) ($speaking_stack_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
    $speaking_stack_words = isset($speaking_stack_pool['words']) && is_array($speaking_stack_pool['words']) ? $speaking_stack_pool['words'] : [];
    $speaking_stack_available = $include_payload
        ? (int) ($speaking_stack_pool['available_word_count'] ?? count((array) $speaking_stack_words))
        : (int) ($speaking_stack_pool['available_word_count'] ?? 0);
    $speaking_stack_launch_cap = (int) ($speaking_stack_pool['launch_word_cap'] ?? ll_tools_wordset_games_speaking_stack_launch_word_cap());
    $speaking_stack_launch_words = $include_payload
        ? $speaking_stack_words
        : [];
    $speaking_stack_launch_count = $include_payload
        ? (int) ($speaking_stack_pool['launch_word_count'] ?? count($speaking_stack_launch_words))
        : min($speaking_stack_available, $speaking_stack_launch_cap);
    $speaking_stack_enabled = !empty($speaking_stack_pool['enabled']) && !empty($speaking_stack_pool['service_enabled']);
    if ($speaking_stack_enabled) {
        $catalog['speaking-stack'] = ll_tools_wordset_games_defer_catalog_entry_payload($cards['speaking-stack'] + [
            'minimum_word_count' => $speaking_stack_minimum,
            'available_word_count' => $speaking_stack_available,
            'launch_word_cap' => $speaking_stack_launch_cap,
            'launch_word_count' => $speaking_stack_launch_count,
            'launchable' => $speaking_stack_available >= $speaking_stack_minimum,
            'reason_code' => $speaking_stack_available >= $speaking_stack_minimum
                ? ''
                : (!empty($speaking_stack_pool['reason_code']) ? (string) ($speaking_stack_pool['reason_code']) : 'not_enough_words'),
            'category_ids' => isset($speaking_stack_pool['category_ids']) && is_array($speaking_stack_pool['category_ids']) ? $speaking_stack_pool['category_ids'] : [],
            'words' => $speaking_stack_launch_words,
            'target_field' => (string) ($speaking_stack_pool['target_field'] ?? ''),
            'target_label' => (string) ($speaking_stack_pool['target_label'] ?? ''),
            'provider' => (string) ($speaking_stack_pool['provider'] ?? ''),
            'provider_label' => (string) ($speaking_stack_pool['provider_label'] ?? ''),
            'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($speaking_stack_pool['provider'] ?? ''), (string) ($speaking_stack_pool['local_endpoint'] ?? '')),
        ], $include_payload);
    }

    return $catalog;
}

function ll_tools_wordset_games_strip_speaking_stress_marks(string $text): string {
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    $text = str_replace(["\u{02C8}", "\u{02CC}", "'", '’'], '', $text);
    $text = preg_replace('/\s+/u', ' ', $text);

    return trim((string) $text);
}

function ll_tools_wordset_games_normalize_text_language_code(string $raw): string {
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '';
    }

    if (function_exists('ll_tools_resolve_language_code_from_label')) {
        return (string) ll_tools_resolve_language_code_from_label($raw, 'lower');
    }
    if (function_exists('ll_tools_normalize_language_code')) {
        return (string) ll_tools_normalize_language_code($raw, 'lower');
    }

    return sanitize_key($raw);
}

function ll_tools_wordset_games_get_text_comparison_language_code(int $wordset_id): string {
    $wordset_id = (int) $wordset_id;
    if ($wordset_id <= 0 || !function_exists('ll_tools_get_wordset_target_language')) {
        return '';
    }

    return ll_tools_wordset_games_normalize_text_language_code(
        (string) ll_tools_get_wordset_target_language([$wordset_id], true)
    );
}

function ll_tools_wordset_games_is_turkish_text_language(string $language_code): bool {
    return ll_tools_wordset_games_normalize_text_language_code($language_code) === 'tr';
}

function ll_tools_wordset_games_strip_speaking_text_punctuation(string $text): string {
    $text = wp_strip_all_tags($text);
    $text = str_replace(["\r", "\n", "\t", "\u{00A0}"], ' ', $text);
    $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
    $text = preg_replace('/\s+/u', ' ', (string) $text);

    return trim((string) $text);
}

function ll_tools_wordset_games_prepare_stt_result_text(string $text, string $target_field = 'recording_text', string $language_code = ''): string {
    $target_field = sanitize_key($target_field);
    $text = trim((string) $text);
    if ($text === '') {
        return '';
    }

    if ($target_field === 'recording_ipa') {
        return ll_tools_wordset_games_strip_speaking_stress_marks($text);
    }

    return ll_tools_wordset_games_strip_speaking_text_punctuation($text);
}

function ll_tools_wordset_games_turkish_lowercase(string $text): string {
    $text = strtr($text, [
        'I' => 'ı',
        'İ' => 'i',
        'Ç' => 'ç',
        'Ğ' => 'ğ',
        'Ö' => 'ö',
        'Ş' => 'ş',
        'Ü' => 'ü',
    ]);

    if (function_exists('mb_strtolower')) {
        $text = mb_strtolower($text, 'UTF-8');
    } else {
        $text = strtolower($text);
    }

    return str_replace("\u{0307}", '', $text);
}

function ll_tools_wordset_games_normalize_speaking_text(string $text, string $target_field, string $language_code = ''): string {
    $target_field = sanitize_key($target_field);
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    if ($target_field === 'recording_ipa') {
        if (function_exists('ll_tools_word_grid_normalize_ipa_output')) {
            $text = ll_tools_word_grid_normalize_ipa_output($text, 'ipa');
        } else {
            $text = trim($text);
        }
        $text = ll_tools_wordset_games_strip_speaking_stress_marks($text);
        return trim($text);
    }

    if (function_exists('ll_tools_word_grid_normalize_non_ipa_text')) {
        $text = ll_tools_word_grid_normalize_non_ipa_text($text);
    } else {
        $text = wp_strip_all_tags($text);
        $text = str_replace(["\r", "\n", "\t", "\u{00A0}"], ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text);
    }

    $text = ll_tools_wordset_games_strip_speaking_text_punctuation((string) $text);
    if ($text === '') {
        return '';
    }

    if (ll_tools_wordset_games_is_turkish_text_language($language_code)) {
        $text = ll_tools_wordset_games_turkish_lowercase($text);
    } elseif (function_exists('mb_strtolower')) {
        $text = mb_strtolower($text, 'UTF-8');
    } else {
        $text = strtolower($text);
    }

    return trim($text);
}

function ll_tools_wordset_games_tokenize_speaking_text(string $text, string $target_field, string $language_code = ''): array {
    $target_field = sanitize_key($target_field);
    $normalized = ll_tools_wordset_games_normalize_speaking_text($text, $target_field, $language_code);
    if ($normalized === '') {
        return [];
    }

    if ($target_field === 'recording_ipa' && function_exists('ll_tools_word_grid_tokenize_ipa')) {
        $tokens = ll_tools_word_grid_tokenize_ipa($normalized, 'ipa');
        return array_values(array_filter(array_map('trim', (array) $tokens), static function (string $token): bool {
            return $token !== '';
        }));
    }

    $parts = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
    if (is_array($parts) && count($parts) > 1) {
        return array_values(array_filter(array_map('trim', $parts), static function (string $token): bool {
            return $token !== '';
        }));
    }

    $chars = preg_split('//u', $normalized, -1, PREG_SPLIT_NO_EMPTY);
    return is_array($chars) ? array_values(array_filter(array_map('trim', $chars), static function (string $token): bool {
        return $token !== '';
    })) : [];
}

function ll_tools_wordset_games_array_weighted_levenshtein(array $left, array $right, callable $substitution_cost, float $insert_delete_cost = 1.0): float {
    $left = array_values($left);
    $right = array_values($right);
    $left_count = count($left);
    $right_count = count($right);
    $insert_delete_cost = max(0.0, $insert_delete_cost);

    if ($left_count === 0) {
        return (float) $right_count * $insert_delete_cost;
    }
    if ($right_count === 0) {
        return (float) $left_count * $insert_delete_cost;
    }

    $previous = [];
    for ($index = 0; $index <= $right_count; $index++) {
        $previous[$index] = $index * $insert_delete_cost;
    }

    for ($i = 1; $i <= $left_count; $i++) {
        $current = [$i * $insert_delete_cost];
        $left_token = $left[$i - 1] ?? '';
        for ($j = 1; $j <= $right_count; $j++) {
            $right_token = $right[$j - 1] ?? '';
            $substitution = max(0.0, min(1.0, (float) $substitution_cost($left_token, $right_token)));
            $current[] = min(
                $previous[$j] + $insert_delete_cost,
                $current[$j - 1] + $insert_delete_cost,
                $previous[$j - 1] + $substitution
            );
        }
        $previous = $current;
    }

    return (float) ($previous[$right_count] ?? 0.0);
}

function ll_tools_wordset_games_array_levenshtein(array $left, array $right): int {
    $left = array_values($left);
    $right = array_values($right);
    $left_count = count($left);
    $right_count = count($right);

    if ($left_count === 0) {
        return $right_count;
    }
    if ($right_count === 0) {
        return $left_count;
    }

    $previous = range(0, $right_count);
    for ($i = 1; $i <= $left_count; $i++) {
        $current = [$i];
        $left_token = (string) ($left[$i - 1] ?? '');
        for ($j = 1; $j <= $right_count; $j++) {
            $right_token = (string) ($right[$j - 1] ?? '');
            $cost = ($left_token === $right_token) ? 0 : 1;
            $current[] = min(
                $previous[$j] + 1,
                $current[$j - 1] + 1,
                $previous[$j - 1] + $cost
            );
        }
        $previous = $current;
    }

    return (int) $previous[$right_count];
}

function ll_tools_wordset_games_ipa_similarity_feature_map(): array {
    static $map = null;
    if (is_array($map)) {
        return $map;
    }

    $map = [
        'i' => ['type' => 'vowel', 'height' => 0.0, 'back' => 0.0, 'round' => 0.0],
        'y' => ['type' => 'vowel', 'height' => 0.0, 'back' => 0.0, 'round' => 1.0],
        'ɨ' => ['type' => 'vowel', 'height' => 0.0, 'back' => 2.0, 'round' => 0.0],
        'ʉ' => ['type' => 'vowel', 'height' => 0.0, 'back' => 2.0, 'round' => 1.0],
        'ɯ' => ['type' => 'vowel', 'height' => 0.0, 'back' => 4.0, 'round' => 0.0],
        'u' => ['type' => 'vowel', 'height' => 0.0, 'back' => 4.0, 'round' => 1.0],
        'ɪ' => ['type' => 'vowel', 'height' => 1.0, 'back' => 0.5, 'round' => 0.0],
        'ʏ' => ['type' => 'vowel', 'height' => 1.0, 'back' => 0.5, 'round' => 1.0],
        'ʊ' => ['type' => 'vowel', 'height' => 1.0, 'back' => 3.5, 'round' => 1.0],
        'e' => ['type' => 'vowel', 'height' => 2.0, 'back' => 0.0, 'round' => 0.0],
        'ø' => ['type' => 'vowel', 'height' => 2.0, 'back' => 0.0, 'round' => 1.0],
        'ɘ' => ['type' => 'vowel', 'height' => 2.0, 'back' => 2.0, 'round' => 0.0],
        'ɵ' => ['type' => 'vowel', 'height' => 2.0, 'back' => 2.0, 'round' => 1.0],
        'ɤ' => ['type' => 'vowel', 'height' => 2.0, 'back' => 4.0, 'round' => 0.0],
        'o' => ['type' => 'vowel', 'height' => 2.0, 'back' => 4.0, 'round' => 1.0],
        'ə' => ['type' => 'vowel', 'height' => 3.0, 'back' => 2.0, 'round' => 0.0],
        'ɛ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 0.0, 'round' => 0.0],
        'œ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 0.0, 'round' => 1.0],
        'ɜ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 2.0, 'round' => 0.0],
        'ɞ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 2.0, 'round' => 1.0],
        'ʌ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 3.5, 'round' => 0.0],
        'ɔ' => ['type' => 'vowel', 'height' => 4.0, 'back' => 4.0, 'round' => 1.0],
        'æ' => ['type' => 'vowel', 'height' => 5.0, 'back' => 0.0, 'round' => 0.0],
        'ɐ' => ['type' => 'vowel', 'height' => 5.0, 'back' => 2.0, 'round' => 0.0],
        'a' => ['type' => 'vowel', 'height' => 6.0, 'back' => 1.5, 'round' => 0.0],
        'ɶ' => ['type' => 'vowel', 'height' => 6.0, 'back' => 0.0, 'round' => 1.0],
        'ɑ' => ['type' => 'vowel', 'height' => 6.0, 'back' => 4.0, 'round' => 0.0],
        'ɒ' => ['type' => 'vowel', 'height' => 6.0, 'back' => 4.0, 'round' => 1.0],
        'j' => ['type' => 'glide', 'height' => 0.0, 'back' => 0.0, 'round' => 0.0],
        'ɥ' => ['type' => 'glide', 'height' => 0.0, 'back' => 0.0, 'round' => 1.0],
        'ɰ' => ['type' => 'glide', 'height' => 0.0, 'back' => 4.0, 'round' => 0.0],
        'w' => ['type' => 'glide', 'height' => 0.0, 'back' => 4.0, 'round' => 1.0],
        'p' => ['type' => 'consonant', 'place' => 0.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'b' => ['type' => 'consonant', 'place' => 0.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'm' => ['type' => 'consonant', 'place' => 0.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɸ' => ['type' => 'consonant', 'place' => 0.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'β' => ['type' => 'consonant', 'place' => 0.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'f' => ['type' => 'consonant', 'place' => 1.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'v' => ['type' => 'consonant', 'place' => 1.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɱ' => ['type' => 'consonant', 'place' => 1.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'θ' => ['type' => 'consonant', 'place' => 2.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ð' => ['type' => 'consonant', 'place' => 2.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        't' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'd' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'n' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        's' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'z' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɾ' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'tap', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'r' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'trill', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'ɹ' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'l' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 1.0, 'rhotic' => 0.0],
        'ɫ' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 1.0, 'rhotic' => 0.0],
        'ɬ' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 1.0, 'rhotic' => 0.0],
        'ɮ' => ['type' => 'consonant', 'place' => 3.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 1.0, 'rhotic' => 0.0],
        'ʃ' => ['type' => 'consonant', 'place' => 4.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʒ' => ['type' => 'consonant', 'place' => 4.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʈ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɖ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɳ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʂ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʐ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɻ' => ['type' => 'consonant', 'place' => 5.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'c' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɟ' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɲ' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ç' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʝ' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʎ' => ['type' => 'consonant', 'place' => 6.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 1.0, 'rhotic' => 0.0],
        'k' => ['type' => 'consonant', 'place' => 7.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'g' => ['type' => 'consonant', 'place' => 7.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ŋ' => ['type' => 'consonant', 'place' => 7.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'x' => ['type' => 'consonant', 'place' => 7.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɣ' => ['type' => 'consonant', 'place' => 7.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'q' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɢ' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'stop', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɴ' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'nasal', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'χ' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʁ' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'ʀ' => ['type' => 'consonant', 'place' => 8.0, 'manner' => 'trill', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 1.0],
        'ħ' => ['type' => 'consonant', 'place' => 9.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʕ' => ['type' => 'consonant', 'place' => 9.0, 'manner' => 'approximant', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'h' => ['type' => 'consonant', 'place' => 10.0, 'manner' => 'fricative', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ɦ' => ['type' => 'consonant', 'place' => 10.0, 'manner' => 'fricative', 'voice' => 1.0, 'lateral' => 0.0, 'rhotic' => 0.0],
        'ʔ' => ['type' => 'consonant', 'place' => 10.0, 'manner' => 'stop', 'voice' => 0.0, 'lateral' => 0.0, 'rhotic' => 0.0],
    ];

    return $map;
}

function ll_tools_wordset_games_parse_ipa_similarity_token(string $token): array {
    $token = ll_tools_wordset_games_normalize_speaking_text($token, 'recording_ipa');
    if ($token === '') {
        return [
            'base_units' => [],
            'modifiers' => [],
        ];
    }

    $chars = preg_split('//u', $token, -1, PREG_SPLIT_NO_EMPTY);
    if (!$chars) {
        return [
            'base_units' => [$token],
            'modifiers' => [],
        ];
    }

    $base_units = [];
    $modifiers = [];
    foreach ($chars as $char) {
        if (function_exists('ll_tools_word_grid_is_ipa_separator') && ll_tools_word_grid_is_ipa_separator($char, 'ipa')) {
            continue;
        }
        if (function_exists('ll_tools_word_grid_is_ipa_tie_bar') && ll_tools_word_grid_is_ipa_tie_bar($char, 'ipa')) {
            continue;
        }
        if ((function_exists('ll_tools_word_grid_is_ipa_combining_mark') && ll_tools_word_grid_is_ipa_combining_mark($char))
            || (function_exists('ll_tools_word_grid_is_ipa_post_modifier') && ll_tools_word_grid_is_ipa_post_modifier($char, 'ipa'))) {
            $modifiers[] = $char;
            continue;
        }
        $base_units[] = $char;
    }

    if (empty($base_units)) {
        $base_units[] = $token;
    }

    return [
        'base_units' => array_values($base_units),
        'modifiers' => array_values(array_unique($modifiers)),
    ];
}

function ll_tools_wordset_games_ipa_modifier_weight(string $modifier): float {
    static $weights = [
        'ʰ' => 0.08,
        'ʷ' => 0.08,
        'ʲ' => 0.08,
        'ˠ' => 0.08,
        'ˤ' => 0.08,
        'ʱ' => 0.08,
        '̪' => 0.06,
        '̥' => 0.06,
        '̬' => 0.06,
        '̟' => 0.05,
        '̠' => 0.05,
        '̃' => 0.06,
        'ː' => 0.05,
        'ˑ' => 0.04,
    ];

    return (float) ($weights[$modifier] ?? 0.06);
}

function ll_tools_wordset_games_ipa_modifier_penalty(array $left_modifiers, array $right_modifiers): float {
    $left_lookup = array_fill_keys(array_values(array_filter(array_map('strval', $left_modifiers))), true);
    $right_lookup = array_fill_keys(array_values(array_filter(array_map('strval', $right_modifiers))), true);
    $difference = array_unique(array_merge(
        array_diff(array_keys($left_lookup), array_keys($right_lookup)),
        array_diff(array_keys($right_lookup), array_keys($left_lookup))
    ));

    if (empty($difference)) {
        return 0.0;
    }

    $penalty = 0.0;
    foreach ($difference as $modifier) {
        $penalty += ll_tools_wordset_games_ipa_modifier_weight((string) $modifier);
    }

    return min(0.32, $penalty);
}

function ll_tools_wordset_games_ipa_symbol_similarity(string $left_symbol, string $right_symbol): float {
    $left_symbol = trim((string) $left_symbol);
    $right_symbol = trim((string) $right_symbol);
    if ($left_symbol === '' || $right_symbol === '') {
        return 0.0;
    }
    if ($left_symbol === $right_symbol) {
        return 1.0;
    }

    $feature_map = ll_tools_wordset_games_ipa_similarity_feature_map();
    $left = $feature_map[$left_symbol] ?? null;
    $right = $feature_map[$right_symbol] ?? null;
    if (!is_array($left) || !is_array($right)) {
        return 0.0;
    }

    $left_type = (string) ($left['type'] ?? '');
    $right_type = (string) ($right['type'] ?? '');
    $left_vowel_like = in_array($left_type, ['vowel', 'glide'], true);
    $right_vowel_like = in_array($right_type, ['vowel', 'glide'], true);

    if ($left_vowel_like && $right_vowel_like) {
        $height_penalty = abs((float) ($left['height'] ?? 0.0) - (float) ($right['height'] ?? 0.0)) / 6.0;
        $back_penalty = abs((float) ($left['back'] ?? 0.0) - (float) ($right['back'] ?? 0.0)) / 4.0;
        $round_penalty = abs((float) ($left['round'] ?? 0.0) - (float) ($right['round'] ?? 0.0));
        $type_penalty = ($left_type === $right_type) ? 0.0 : 0.12;
        $score = 1.0 - (($height_penalty * 0.45) + ($back_penalty * 0.35) + ($round_penalty * 0.20) + $type_penalty);
        return max(0.0, min(1.0, $score));
    }

    if ($left_type === 'consonant' && $right_type === 'consonant') {
        $left_manner = (string) ($left['manner'] ?? '');
        $right_manner = (string) ($right['manner'] ?? '');
        if ($left_manner === $right_manner) {
            $manner_penalty = 0.0;
        } elseif (in_array($left_manner, ['tap', 'trill', 'approximant'], true) && in_array($right_manner, ['tap', 'trill', 'approximant'], true)) {
            $manner_penalty = 0.14;
        } elseif (in_array($left_manner, ['fricative', 'approximant'], true) && in_array($right_manner, ['fricative', 'approximant'], true)) {
            $manner_penalty = 0.20;
        } elseif (in_array($left_manner, ['stop', 'fricative'], true) && in_array($right_manner, ['stop', 'fricative'], true)) {
            $manner_penalty = 0.28;
        } elseif (in_array($left_manner, ['stop', 'nasal'], true) && in_array($right_manner, ['stop', 'nasal'], true)) {
            $manner_penalty = 0.24;
        } else {
            $manner_penalty = 0.34;
        }

        $place_penalty = min(0.36, abs((float) ($left['place'] ?? 0.0) - (float) ($right['place'] ?? 0.0)) * 0.075);
        $voice_penalty = ((float) ($left['voice'] ?? 0.0) === (float) ($right['voice'] ?? 0.0)) ? 0.0 : 0.10;
        $lateral_penalty = ((float) ($left['lateral'] ?? 0.0) === (float) ($right['lateral'] ?? 0.0)) ? 0.0 : 0.08;
        $rhotic_penalty = ((float) ($left['rhotic'] ?? 0.0) === (float) ($right['rhotic'] ?? 0.0)) ? 0.0 : 0.06;

        $score = 1.0 - ($manner_penalty + $place_penalty + $voice_penalty + $lateral_penalty + $rhotic_penalty);
        return max(0.0, min(1.0, $score));
    }

    return 0.0;
}

function ll_tools_wordset_games_ipa_token_similarity(string $left_token, string $right_token): float {
    $left_token = trim((string) $left_token);
    $right_token = trim((string) $right_token);
    if ($left_token === '' || $right_token === '') {
        return 0.0;
    }
    if ($left_token === $right_token) {
        return 1.0;
    }

    $left_parts = ll_tools_wordset_games_parse_ipa_similarity_token($left_token);
    $right_parts = ll_tools_wordset_games_parse_ipa_similarity_token($right_token);
    $left_units = (array) ($left_parts['base_units'] ?? []);
    $right_units = (array) ($right_parts['base_units'] ?? []);

    if (empty($left_units) || empty($right_units)) {
        return 0.0;
    }

    $base_distance = ll_tools_wordset_games_array_weighted_levenshtein(
        $left_units,
        $right_units,
        static function ($left_unit, $right_unit): float {
            return 1.0 - ll_tools_wordset_games_ipa_symbol_similarity((string) $left_unit, (string) $right_unit);
        }
    );
    $base_score = max(0.0, 1.0 - ($base_distance / max(count($left_units), count($right_units), 1)));
    $modifier_penalty = ll_tools_wordset_games_ipa_modifier_penalty(
        (array) ($left_parts['modifiers'] ?? []),
        (array) ($right_parts['modifiers'] ?? [])
    );

    return max(0.0, min(1.0, $base_score - $modifier_penalty));
}

function ll_tools_wordset_games_similarity_score_ipa(string $expected, string $actual): float {
    $expected_tokens = ll_tools_wordset_games_tokenize_speaking_text($expected, 'recording_ipa');
    $actual_tokens = ll_tools_wordset_games_tokenize_speaking_text($actual, 'recording_ipa');
    if (empty($expected_tokens) || empty($actual_tokens)) {
        return 0.0;
    }
    if ($expected_tokens === $actual_tokens) {
        return 100.0;
    }

    $token_distance = ll_tools_wordset_games_array_weighted_levenshtein(
        $expected_tokens,
        $actual_tokens,
        static function ($left_token, $right_token): float {
            return 1.0 - ll_tools_wordset_games_ipa_token_similarity((string) $left_token, (string) $right_token);
        }
    );
    $max_tokens = max(count($expected_tokens), count($actual_tokens), 1);
    $token_score = max(0.0, (1.0 - ($token_distance / $max_tokens)) * 100.0);

    $expected_units = [];
    foreach ($expected_tokens as $token) {
        $expected_units = array_merge($expected_units, (array) (ll_tools_wordset_games_parse_ipa_similarity_token((string) $token)['base_units'] ?? []));
    }
    $actual_units = [];
    foreach ($actual_tokens as $token) {
        $actual_units = array_merge($actual_units, (array) (ll_tools_wordset_games_parse_ipa_similarity_token((string) $token)['base_units'] ?? []));
    }

    if (empty($expected_units) || empty($actual_units)) {
        return round($token_score, 2);
    }

    $unit_distance = ll_tools_wordset_games_array_weighted_levenshtein(
        $expected_units,
        $actual_units,
        static function ($left_unit, $right_unit): float {
            return 1.0 - ll_tools_wordset_games_ipa_symbol_similarity((string) $left_unit, (string) $right_unit);
        }
    );
    $max_units = max(count($expected_units), count($actual_units), 1);
    $unit_score = max(0.0, (1.0 - ($unit_distance / $max_units)) * 100.0);

    return round(($token_score * 0.72) + ($unit_score * 0.28), 2);
}

function ll_tools_wordset_games_similarity_score(string $expected, string $actual, string $target_field, string $language_code = ''): float {
    $target_field = sanitize_key($target_field);
    if ($target_field === 'recording_ipa') {
        return ll_tools_wordset_games_similarity_score_ipa($expected, $actual);
    }

    $expected_tokens = ll_tools_wordset_games_tokenize_speaking_text($expected, $target_field, $language_code);
    $actual_tokens = ll_tools_wordset_games_tokenize_speaking_text($actual, $target_field, $language_code);

    if (empty($expected_tokens) || empty($actual_tokens)) {
        return 0.0;
    }

    if ($expected_tokens === $actual_tokens) {
        return 100.0;
    }

    $distance = ll_tools_wordset_games_array_levenshtein($expected_tokens, $actual_tokens);
    $max_tokens = max(count($expected_tokens), count($actual_tokens), 1);
    $token_score = max(0.0, (1.0 - ($distance / $max_tokens)) * 100.0);

    $expected_string = implode(' ', $expected_tokens);
    $actual_string = implode(' ', $actual_tokens);
    $char_distance = ll_tools_wordset_games_array_levenshtein(
        preg_split('//u', $expected_string, -1, PREG_SPLIT_NO_EMPTY) ?: [],
        preg_split('//u', $actual_string, -1, PREG_SPLIT_NO_EMPTY) ?: []
    );
    $expected_char_count = function_exists('mb_strlen') ? mb_strlen($expected_string, 'UTF-8') : strlen($expected_string);
    $actual_char_count = function_exists('mb_strlen') ? mb_strlen($actual_string, 'UTF-8') : strlen($actual_string);
    $max_chars = max((int) $expected_char_count, (int) $actual_char_count, 1);
    $char_score = max(0.0, (1.0 - ($char_distance / $max_chars)) * 100.0);

    return round(($token_score + $char_score) / 2.0, 2);
}

function ll_tools_wordset_games_score_bucket(float $score): string {
    if ($score >= 90.0) {
        return 'right';
    }
    if ($score >= 65.0) {
        return 'close';
    }
    return 'wrong';
}

function ll_tools_wordset_games_get_word_audio_posts(int $word_id): array {
    $word_id = (int) $word_id;
    if ($word_id <= 0) {
        return [];
    }

    $audio_posts = get_posts([
        'post_type' => 'word_audio',
        'post_status' => 'publish',
        'post_parent' => $word_id,
        'posts_per_page' => -1,
        'orderby' => 'date',
        'order' => 'DESC',
        'suppress_filters' => true,
        'no_found_rows' => true,
    ]);

    return array_values(array_filter((array) $audio_posts, static function ($post): bool {
        return $post instanceof WP_Post;
    }));
}

function ll_tools_wordset_games_get_audio_duration_cache_meta_key(): string {
    return '_ll_wordset_games_audio_duration_seconds';
}

function ll_tools_wordset_games_get_audio_duration_signature_meta_key(): string {
    return '_ll_wordset_games_audio_duration_signature';
}

function ll_tools_wordset_games_count_isolation_words(string $text): int {
    $text = trim($text);
    if ($text === '') {
        return 0;
    }

    if (function_exists('ll_tools_trim_isolation_transcript')) {
        $text = ll_tools_trim_isolation_transcript($text);
    }

    $text = preg_replace('/[.,!?;:()\[\]{}"“”«»…]+/u', ' ', $text);
    $tokens = preg_split('/\s+/u', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY);

    return is_array($tokens) ? count($tokens) : 0;
}

function ll_tools_wordset_games_build_audio_duration_signature(string $stored_audio_path): string {
    $stored_audio_path = trim((string) $stored_audio_path);
    if ($stored_audio_path === '') {
        return '';
    }

    $absolute_path = ll_tools_wordset_games_resolve_audio_absolute_path($stored_audio_path);
    if ($absolute_path === '') {
        return md5($stored_audio_path);
    }

    $size = @filesize($absolute_path);
    $mtime = @filemtime($absolute_path);

    return md5(wp_normalize_path($absolute_path) . '|' . (string) $size . '|' . (string) $mtime . '|' . $stored_audio_path);
}

function ll_tools_wordset_games_get_audio_duration_seconds(int $audio_post_id, string $stored_audio_path = ''): ?float {
    $audio_post_id = (int) $audio_post_id;
    if ($audio_post_id <= 0) {
        return null;
    }

    if ($stored_audio_path === '') {
        $stored_audio_path = trim((string) get_post_meta($audio_post_id, 'audio_file_path', true));
    }
    if ($stored_audio_path === '') {
        return null;
    }

    $signature = ll_tools_wordset_games_build_audio_duration_signature($stored_audio_path);
    $duration_meta_key = ll_tools_wordset_games_get_audio_duration_cache_meta_key();
    $signature_meta_key = ll_tools_wordset_games_get_audio_duration_signature_meta_key();
    $cached_signature = (string) get_post_meta($audio_post_id, $signature_meta_key, true);
    $cached_duration = get_post_meta($audio_post_id, $duration_meta_key, true);

    if ($signature !== '' && $cached_signature === $signature && $cached_duration !== '') {
        return round((float) $cached_duration, 3);
    }

    $absolute_path = ll_tools_wordset_games_resolve_audio_absolute_path($stored_audio_path);
    if ($absolute_path === '') {
        return null;
    }

    $info = ll_tools_analyze_audio_file($absolute_path);
    $seconds = null;
    if (isset($info['playtime_seconds']) && is_numeric($info['playtime_seconds'])) {
        $seconds = (float) $info['playtime_seconds'];
    } elseif (isset($info['audio']['playtime_seconds']) && is_numeric($info['audio']['playtime_seconds'])) {
        $seconds = (float) $info['audio']['playtime_seconds'];
    }

    if ($seconds === null || $seconds <= 0) {
        return null;
    }

    $seconds = round($seconds, 3);
    update_post_meta($audio_post_id, $duration_meta_key, $seconds);
    if ($signature !== '') {
        update_post_meta($audio_post_id, $signature_meta_key, $signature);
    }

    return $seconds;
}

function ll_tools_wordset_games_is_speaking_suitable_isolation_audio(
    int $audio_post_id,
    string $stored_audio_path = '',
    string $recording_text = '',
    string $target_field = 'recording_text'
): bool {
    $target_field = (($target_field === 'recording_ipa') ? 'recording_ipa' : 'recording_text');
    $max_word_count = ll_tools_wordset_games_speaking_isolation_max_word_count();
    $recording_text = trim((string) $recording_text);
    if ($target_field !== 'recording_ipa'
        && $recording_text !== ''
        && ll_tools_wordset_games_count_isolation_words($recording_text) > $max_word_count) {
        return false;
    }

    $duration_seconds = ll_tools_wordset_games_get_audio_duration_seconds($audio_post_id, $stored_audio_path);
    if ($duration_seconds !== null && $duration_seconds > ll_tools_wordset_games_speaking_isolation_max_duration_seconds()) {
        return false;
    }

    return true;
}

function ll_tools_wordset_games_get_audio_details(int $word_id, string $recording_type = '', array $args = []): array {
    $word_id = (int) $word_id;
    $target_type = ll_tools_normalize_practice_recording_type_slug($recording_type);
    $args = wp_parse_args($args, [
        'speaking_short_only' => false,
        'target_field' => 'recording_text',
        'public_only' => false,
    ]);
    $speaking_short_only = !empty($args['speaking_short_only']);
    $target_field = (($args['target_field'] ?? '') === 'recording_ipa') ? 'recording_ipa' : 'recording_text';
    if ($word_id <= 0) {
        return [
            'audio_post_id' => 0,
            'recording_type' => $target_type,
            'url' => '',
            'recording_ipa' => '',
            'recording_text' => '',
            'stored_path' => '',
            'duration_seconds' => null,
        ];
    }

    $word_audio_posts = ll_tools_wordset_games_get_word_audio_posts($word_id);
    if ($target_type !== '') {
        $word_audio_posts = array_values(array_filter($word_audio_posts, static function ($audio_post) use ($target_type): bool {
            if (!($audio_post instanceof WP_Post)) {
                return false;
            }

            $entry_type = ll_tools_wordset_games_get_audio_recording_type($audio_post);

            return $entry_type === $target_type;
        }));
    }
    if (empty($word_audio_posts)) {
        return [
            'audio_post_id' => 0,
            'recording_type' => $target_type,
            'url' => '',
            'recording_ipa' => '',
            'recording_text' => '',
            'stored_path' => '',
            'duration_seconds' => null,
        ];
    }

    $preferred_speaker = function_exists('ll_tools_get_preferred_speaker_from_audio_posts')
        ? ll_tools_get_preferred_speaker_from_audio_posts($word_audio_posts)
        : 0;
    $prioritized_audio = function_exists('ll_get_prioritized_audio')
        ? ll_get_prioritized_audio($word_audio_posts, $preferred_speaker)
        : null;

    $candidate_audio_posts = [];
    if ($prioritized_audio instanceof WP_Post) {
        $candidate_audio_posts[] = $prioritized_audio;
    }
    foreach ($word_audio_posts as $audio_post) {
        if (!($audio_post instanceof WP_Post)) {
            continue;
        }
        if ($prioritized_audio instanceof WP_Post && (int) $audio_post->ID === (int) $prioritized_audio->ID) {
            continue;
        }
        $candidate_audio_posts[] = $audio_post;
    }

    foreach ($candidate_audio_posts as $audio_post) {
        if ($args['public_only'] && $audio_post->post_password !== '') {
            continue;
        }
        $audio_path = trim((string) get_post_meta($audio_post->ID, 'audio_file_path', true));
        if ($audio_path === '') {
            continue;
        }

        $recording_text = trim((string) get_post_meta($audio_post->ID, 'recording_text', true));
        if ($target_type === 'isolation' && $recording_text !== '' && function_exists('ll_tools_trim_isolation_transcript')) {
            $recording_text = ll_tools_trim_isolation_transcript($recording_text);
        }

        if ($speaking_short_only && $target_type === 'isolation'
            && !ll_tools_wordset_games_is_speaking_suitable_isolation_audio((int) $audio_post->ID, $audio_path, $recording_text, $target_field)) {
            continue;
        }

        $duration_seconds = ($speaking_short_only && $target_type === 'isolation')
            ? ll_tools_wordset_games_get_audio_duration_seconds((int) $audio_post->ID, $audio_path)
            : null;

        if (function_exists('ll_tools_resolve_audio_file_url')) {
            $audio_url = (string) ll_tools_resolve_audio_file_url($audio_path);
        } else {
            $audio_url = (0 === strpos($audio_path, 'http')) ? $audio_path : site_url($audio_path);
        }
        if ($audio_url === '') {
            continue;
        }

        $resolved_type = ll_tools_wordset_games_get_audio_recording_type($audio_post);

        return [
            'audio_post_id' => (int) $audio_post->ID,
            'recording_type' => $resolved_type !== '' ? $resolved_type : $target_type,
            'url' => $audio_url,
            'recording_ipa' => trim((string) get_post_meta($audio_post->ID, 'recording_ipa', true)),
            'recording_text' => $recording_text,
            'stored_path' => $audio_path,
            'duration_seconds' => $duration_seconds,
        ];
    }

    return [
        'audio_post_id' => 0,
        'recording_type' => $target_type,
        'url' => '',
        'recording_ipa' => '',
        'recording_text' => '',
        'stored_path' => '',
        'duration_seconds' => null,
    ];
}

function ll_tools_wordset_games_get_best_correct_audio_url(int $word_id, array $word_data = []): string {
    return (string) (ll_tools_wordset_games_get_audio_details((int) $word_id, '')['url'] ?? '');
}

function ll_tools_wordset_games_get_speaking_display_texts(int $word_id, string $target_field, array $word_data = []): array {
    $word_id = (int) $word_id;
    $target_field = sanitize_key($target_field);

    $title = trim((string) ($word_data['title'] ?? ''));
    if ($title === '' && $word_id > 0) {
        $title = html_entity_decode((string) get_the_title($word_id), ENT_QUOTES, 'UTF-8');
    }
    $title = trim((string) $title);

    $ipa = trim((string) ($word_data['recording_ipa'] ?? ''));
    if ($ipa === '' && $word_id > 0) {
        $ipa = trim((string) ll_tools_get_wordset_speaking_game_target_value($word_id, 'recording_ipa', $word_data));
    }

    $target_text = ll_tools_get_wordset_speaking_game_target_value($word_id, $target_field, $word_data);

    return [
        'title' => $title,
        'ipa' => $ipa,
        'target_text' => $target_text,
        'target_field' => $target_field,
        'target_label' => $target_field === 'recording_ipa'
            ? __('IPA', 'll-tools-text-domain')
            : ($target_field === 'reference_stt'
                ? __('Cached reference STT', 'll-tools-text-domain')
                : __('Written text', 'll-tools-text-domain')),
    ];
}

function ll_tools_wordset_games_get_assemblyai_reference_cache_meta_key(): string {
    return '_ll_speaking_game_assemblyai_reference_cache';
}

function ll_tools_wordset_games_resolve_audio_absolute_path(string $stored_audio_path): string {
    $stored_audio_path = trim((string) $stored_audio_path);
    if ($stored_audio_path === '' || preg_match('#^https?://#i', $stored_audio_path)) {
        return '';
    }

    $candidate = wp_normalize_path(ABSPATH . ltrim($stored_audio_path, "/\\"));
    if (!is_readable($candidate) || !is_file($candidate)) {
        return '';
    }

    $real = realpath($candidate);
    if (!is_string($real) || $real === '') {
        return '';
    }

    return wp_normalize_path($real);
}

function ll_tools_wordset_games_get_audio_signature(string $absolute_path, string $stored_audio_path = ''): string {
    $absolute_path = wp_normalize_path($absolute_path);
    $stored_audio_path = trim((string) $stored_audio_path);
    if ($absolute_path === '' || !is_file($absolute_path)) {
        return '';
    }

    $file_size = (string) @filesize($absolute_path);
    $file_mtime = (string) @filemtime($absolute_path);

    return md5($stored_audio_path . '|' . $absolute_path . '|' . $file_size . '|' . $file_mtime);
}

function ll_tools_wordset_games_get_assemblyai_reference_cache_key(array $request_config): string {
    $payload = [
        'profile' => sanitize_key((string) ($request_config['profile'] ?? '')),
        'language_code' => sanitize_key((string) ($request_config['language_code'] ?? '')),
        'speech_models' => array_values(array_map('sanitize_key', (array) ($request_config['speech_models'] ?? []))),
        'language_detection' => !empty($request_config['language_detection']),
        'language_detection_options' => is_array($request_config['language_detection_options'] ?? null)
            ? $request_config['language_detection_options']
            : [],
    ];

    return md5((string) wp_json_encode($payload));
}

/** Only a cache miss can start provider work. Serialize all variants stored in the same meta row. */
function ll_tools_wordset_games_cached_reference(
    int $audio_post_id,
    string $meta_key,
    string $cache_key,
    string $signature,
    callable $generate
): array|WP_Error {
    global $wpdb;

    $read = static function () use ($audio_post_id, $meta_key, $cache_key, $signature, $wpdb): array {
        $wpdb->last_error = '';
        $rows = get_post_meta($audio_post_id, $meta_key, true);
        if ($wpdb->last_error !== '') {
            wp_cache_delete($audio_post_id, 'post_meta');
            return [null, null];
        }
        $rows = is_array($rows) ? $rows : [];
        $row = $rows[$cache_key] ?? null;
        $hit = is_array($row) && ($row['signature'] ?? '') === $signature && trim((string) ($row['text'] ?? '')) !== '';
        return [$rows, $hit ? $row : null];
    };

    [, $cached] = $read();
    if ($cached !== null) {
        return $cached;
    }

    $lease = ll_tools_mutation_job_acquire('speaking_reference', $audio_post_id . ':' . $meta_key);
    if (is_wp_error($lease)) {
        return ll_tools_wordset_games_speaking_busy_error();
    }
    try {
        // A concurrent request may have filled the row since the first read.
        wp_cache_delete($audio_post_id, 'post_meta');
        [$rows, $cached] = $read();
        if ($cached !== null) {
            return $cached;
        }
        if ($rows === null) {
            return ll_tools_wordset_games_speaking_busy_error();
        }

        $error = ll_tools_wordset_games_reserve_transcription_attempt();
        if (is_wp_error($error)) {
            return $error;
        }
        $row = $generate();
        if (is_wp_error($row)) {
            return $row;
        }
        if (ll_tools_mutation_job_owns($lease)) {
            $rows[$cache_key] = $row;
            update_post_meta($audio_post_id, $meta_key, wp_slash($rows));
        }
        return $row;
    } finally {
        ll_tools_mutation_job_release($lease);
    }
}

function ll_tools_wordset_games_get_cached_assemblyai_reference_transcript(int $audio_post_id, string $stored_audio_path, array $request_config) {
    $audio_post_id = (int) $audio_post_id;
    if ($audio_post_id <= 0) {
        return new WP_Error('missing_reference_audio', __('This word does not have a saved isolation recording for speaking practice.', 'll-tools-text-domain'));
    }

    if (!function_exists('ll_tools_assemblyai_transcribe_audio_file')) {
        return new WP_Error('assemblyai_unavailable', __('AssemblyAI integration is not available.', 'll-tools-text-domain'));
    }

    $absolute_path = ll_tools_wordset_games_resolve_audio_absolute_path($stored_audio_path);
    if ($absolute_path === '') {
        return new WP_Error('missing_reference_audio_file', __('The saved isolation recording could not be found on disk.', 'll-tools-text-domain'));
    }

    $cache_key = ll_tools_wordset_games_get_assemblyai_reference_cache_key($request_config);
    $signature = ll_tools_wordset_games_get_audio_signature($absolute_path, $stored_audio_path);
    $meta_key = ll_tools_wordset_games_get_assemblyai_reference_cache_meta_key();

    return ll_tools_wordset_games_cached_reference(
        $audio_post_id, $meta_key, $cache_key, $signature,
        static function () use ($absolute_path, $request_config, $signature) {
            $language_code = sanitize_key((string) ($request_config['language_code'] ?? ''));
            $assembly_options = [
                'speech_models' => array_values(array_filter(array_map('sanitize_key', (array) ($request_config['speech_models'] ?? [])))),
                'language_detection' => !empty($request_config['language_detection']),
                'language_detection_options' => is_array($request_config['language_detection_options'] ?? null)
                    ? $request_config['language_detection_options']
                    : [],
            ];
            $result = ll_tools_assemblyai_transcribe_audio_file($absolute_path, $language_code, $assembly_options);
            if (is_wp_error($result)) {
                return $result;
            }

            $text = ll_tools_wordset_games_prepare_stt_result_text(
                trim((string) ($result['text'] ?? '')),
                'recording_text'
            );
            if ($text === '') {
                return new WP_Error('empty_reference_transcript', __('The saved isolation recording could not be transcribed.', 'll-tools-text-domain'));
            }

            return [
                'text' => $text,
                'signature' => $signature,
                'profile' => sanitize_key((string) ($request_config['profile'] ?? '')),
                'profile_label' => trim((string) ($request_config['profile_label'] ?? '')),
                'language_code' => sanitize_key((string) ($result['language_code'] ?? $language_code)),
                'speech_model_used' => trim((string) ($result['speech_model_used'] ?? '')),
                'cached_at' => time(),
            ];
        }
    );
}

function ll_tools_wordset_games_get_hosted_reference_cache_key(string $endpoint, string $target_field): string {
    $endpoint = function_exists('ll_tools_sanitize_wordset_local_transcription_endpoint')
        ? ll_tools_sanitize_wordset_local_transcription_endpoint($endpoint)
        : trim($endpoint);
    $target_field = (($target_field === 'recording_ipa') ? 'recording_ipa' : 'recording_text');

    return md5($endpoint . '|' . $target_field);
}

function ll_tools_wordset_games_get_cached_hosted_reference_transcript(
    int $wordset_id,
    int $word_id,
    string $word_title,
    int $audio_post_id,
    string $stored_audio_path,
    array $service_config
) {
    $audio_post_id = (int) $audio_post_id;
    if ($audio_post_id <= 0) {
        return new WP_Error('missing_reference_audio', __('This word does not have a saved isolation recording for speaking practice.', 'll-tools-text-domain'));
    }

    $endpoint = trim((string) ($service_config['local_endpoint'] ?? ''));
    if ($endpoint === '' || !function_exists('ll_tools_remote_stt_transcribe_audio_file')) {
        return new WP_Error('stt_missing_endpoint', __('Hosted STT API is not configured for reference transcript scoring.', 'll-tools-text-domain'));
    }

    $absolute_path = ll_tools_wordset_games_resolve_audio_absolute_path($stored_audio_path);
    if ($absolute_path === '') {
        return new WP_Error('missing_reference_audio_file', __('The saved isolation recording could not be found on disk.', 'll-tools-text-domain'));
    }

    $target_field = (($service_config['target_field'] ?? '') === 'recording_ipa') ? 'recording_ipa' : 'recording_text';
    $cache_key = ll_tools_wordset_games_get_hosted_reference_cache_key($endpoint, $target_field);
    $signature = ll_tools_wordset_games_get_audio_signature($absolute_path, $stored_audio_path);
    $meta_key = '_ll_speaking_game_hosted_reference_cache';

    return ll_tools_wordset_games_cached_reference(
        $audio_post_id, $meta_key, $cache_key, $signature,
        static function () use ($wordset_id, $word_id, $word_title, $absolute_path, $target_field, $endpoint, $signature) {
            $token = function_exists('ll_tools_get_wordset_transcription_api_token')
                ? ll_tools_get_wordset_transcription_api_token([$wordset_id], true)
                : '';
            $result = ll_tools_remote_stt_transcribe_audio_file($endpoint, $absolute_path, [
                'token' => $token,
                'filename' => sanitize_file_name(wp_basename($absolute_path)),
                'fields' => [
                    'wordset_id' => (string) $wordset_id,
                    'word_id' => $word_id > 0 ? (string) $word_id : '',
                    'word_title' => $word_title,
                    'recording_type' => 'speaking_reference',
                    'target_field' => $target_field,
                ],
            ]);
            if (is_wp_error($result)) {
                return $result;
            }

            $text = ll_tools_wordset_games_prepare_stt_result_text(
                trim((string) ($result['transcript'] ?? '')),
                $target_field
            );
            if ($text === '') {
                return new WP_Error('empty_reference_transcript', __('The saved isolation recording could not be transcribed.', 'll-tools-text-domain'));
            }

            return [
                'text' => $text,
                'signature' => $signature,
                'endpoint' => $endpoint,
                'target_field' => $target_field,
                'cached_at' => time(),
            ];
        }
    );
}

/** Check only this word's memberships, never the whole launch pool on each turn. */
function ll_tools_wordset_games_speaking_word_is_visible(int $word_id, string $game_slug): bool {
    global $wpdb;
    $wpdb->last_error = '';
    $category_ids = wp_get_object_terms($word_id, 'word-category', [
        'fields' => 'ids',
        'suppress_filter' => true,
    ]);
    if (!is_array($category_ids) || $wpdb->last_error !== '') {
        return false;
    }

    $complete = true;
    $visible_ids = ll_tools_filter_category_ids_for_user($category_ids, get_current_user_id(), $complete);
    if (!$complete) {
        return false;
    }
    foreach ($visible_ids as $category_id) {
        if (ll_tools_is_category_enabled_for_game($category_id, $game_slug, $complete) && $complete) {
            return true;
        }
        if (!$complete) {
            return false;
        }
    }
    return false;
}

function ll_tools_wordset_games_score_speaking_transcript(
    int $wordset_id,
    int $word_id,
    string $transcript,
    string $target_field = '',
    string $game_slug = 'speaking-practice'
): array|WP_Error {
    $wordset_id = (int) $wordset_id;
    $word_id = (int) $word_id;
    $transcript = trim((string) $transcript);
    $target_field = sanitize_key($target_field);

    if ($wordset_id <= 0 || $word_id <= 0) {
        return new WP_Error('invalid_context', __('Invalid word or word set.', 'll-tools-text-domain'));
    }

    $wordset_term = get_term($wordset_id, 'wordset');
    if (!($wordset_term instanceof WP_Term) || is_wp_error($wordset_term)) {
        return new WP_Error('invalid_wordset', __('Word set not found.', 'll-tools-text-domain'));
    }

    $word = get_post($word_id);
    if (!($word instanceof WP_Post) || $word->post_type !== 'words' || $word->post_status !== 'publish') {
        return new WP_Error('invalid_word', __('Word not found.', 'll-tools-text-domain'));
    }
    if (function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_term)) {
        return new WP_Error('forbidden', __('You do not have permission.', 'll-tools-text-domain'));
    }
    if (!has_term($wordset_id, 'wordset', $word)) {
        return new WP_Error('invalid_word', __('Word does not belong to the selected word set.', 'll-tools-text-domain'));
    }
    if (!ll_tools_wordset_games_speaking_word_is_visible($word_id, $game_slug)) {
        return new WP_Error('invalid_word', __('Word not found.', 'll-tools-text-domain'));
    }
    if ($transcript === '') {
        return new WP_Error('empty_transcript', __('Transcript is empty.', 'll-tools-text-domain'));
    }

    $config = function_exists('ll_tools_get_wordset_speaking_game_config')
        ? ll_tools_get_wordset_speaking_game_config([$wordset_id], true)
        : [];
    $configured_target = sanitize_key((string) ($config['target'] ?? 'recording_text'));
    $provider = sanitize_key((string) ($config['provider'] ?? ''));
    if ($target_field === '') {
        $target_field = $configured_target;
    }
    if ($target_field !== $configured_target) {
        return new WP_Error('target_mismatch', __('Invalid speaking target.', 'll-tools-text-domain'));
    }

    $isolation_audio = ll_tools_wordset_games_get_audio_details($word_id, 'isolation', [
        'speaking_short_only' => true,
        'target_field' => $target_field,
    ]);
    $display_word_data = [
        'title' => $word->post_title,
        'recording_text' => trim((string) ($isolation_audio['recording_text'] ?? '')),
    ];
    if ($target_field === 'recording_ipa') {
        $display_word_data['recording_ipa'] = trim((string) ($isolation_audio['recording_ipa'] ?? ''));
    }

    $isolation_ipa = trim((string) ($isolation_audio['recording_ipa'] ?? ''));
    $display_texts = ll_tools_wordset_games_get_speaking_display_texts($word_id, $target_field, $display_word_data);
    if ($target_field === 'recording_ipa') {
        $display_texts['ipa'] = $isolation_ipa;
        $display_texts['target_text'] = $isolation_ipa;
    }
    $display_target = ($target_field === 'recording_ipa')
        ? $isolation_ipa
        : trim((string) ($display_texts['target_text'] ?? ''));
    if ($display_target === '') {
        return new WP_Error('missing_target', __('Target text is missing for this word.', 'll-tools-text-domain'));
    }

    $comparison_target = $display_target;
    $comparison_mode = $target_field;
    $comparison_language_code = ($target_field === 'recording_ipa')
        ? ''
        : ll_tools_wordset_games_get_text_comparison_language_code($wordset_id);
    $reference_transcript = '';
    if ($target_field === 'reference_stt') {
        if ($provider === 'assemblyai') {
            $request_config = is_array($config['assemblyai_request'] ?? null) ? $config['assemblyai_request'] : [];
            $cached_reference = ll_tools_wordset_games_get_cached_assemblyai_reference_transcript(
                (int) ($isolation_audio['audio_post_id'] ?? 0),
                (string) ($isolation_audio['stored_path'] ?? ''),
                $request_config
            );
            if (is_wp_error($cached_reference)) {
                return $cached_reference;
            }

            $reference_transcript = trim((string) ($cached_reference['text'] ?? ''));
            if ($reference_transcript === '') {
                return new WP_Error('empty_reference_transcript', __('The saved isolation recording could not be transcribed.', 'll-tools-text-domain'));
            }

            $comparison_target = $reference_transcript;
            $comparison_mode = 'recording_text';
            $comparison_language_code = ll_tools_wordset_games_get_text_comparison_language_code($wordset_id);
        } elseif ($provider === 'hosted_api') {
            $service = function_exists('ll_tools_get_wordset_transcription_service_config')
                ? ll_tools_get_wordset_transcription_service_config([$wordset_id], true)
                : [];
            $cached_reference = ll_tools_wordset_games_get_cached_hosted_reference_transcript(
                $wordset_id,
                $word_id,
                trim((string) $word->post_title),
                (int) ($isolation_audio['audio_post_id'] ?? 0),
                (string) ($isolation_audio['stored_path'] ?? ''),
                $service
            );
            if (is_wp_error($cached_reference)) {
                return $cached_reference;
            }

            $reference_transcript = trim((string) ($cached_reference['text'] ?? ''));
            if ($reference_transcript === '') {
                return new WP_Error('empty_reference_transcript', __('The saved isolation recording could not be transcribed.', 'll-tools-text-domain'));
            }

            $comparison_target = $reference_transcript;
            $comparison_mode = (($service['target_field'] ?? '') === 'recording_ipa') ? 'recording_ipa' : 'recording_text';
            $comparison_language_code = ($comparison_mode === 'recording_ipa')
                ? ''
                : ll_tools_wordset_games_get_text_comparison_language_code($wordset_id);
        } else {
            return new WP_Error('reference_stt_unavailable', __('Cached reference STT is only available with server-side speaking providers.', 'll-tools-text-domain'));
        }
    }

    $normalized_expected = ll_tools_wordset_games_normalize_speaking_text($comparison_target, $comparison_mode, $comparison_language_code);
    $normalized_transcript = ll_tools_wordset_games_normalize_speaking_text($transcript, $comparison_mode, $comparison_language_code);
    if ($normalized_expected === '' || $normalized_transcript === '') {
        return new WP_Error('empty_transcript', __('Transcript could not be normalized.', 'll-tools-text-domain'));
    }

    $score = ll_tools_wordset_games_similarity_score($normalized_expected, $normalized_transcript, $comparison_mode, $comparison_language_code);
    $bucket = ll_tools_wordset_games_score_bucket($score);

    $best_audio_url = trim((string) ($isolation_audio['url'] ?? ''));

    return [
        'wordset_id' => $wordset_id,
        'word_id' => $word_id,
        'target_field' => $target_field,
        'target_label' => (string) ($display_texts['target_label'] ?? ''),
        'target_text' => ($target_field === 'reference_stt' && $reference_transcript !== '') ? $reference_transcript : $display_target,
        'normalized_target_text' => $normalized_expected,
        'normalized_transcript_text' => $normalized_transcript,
        'score' => $score,
        'bucket' => $bucket,
        'display_texts' => $display_texts,
        'best_correct_audio_url' => $best_audio_url,
        'provider' => $provider,
        'comparison_mode' => $comparison_mode,
        'reference_transcript' => $reference_transcript,
    ];
}

function ll_tools_wordset_games_score_best_speaking_match(int $wordset_id, array $word_ids, string $transcript, string $target_field = '') {
    $candidate_ids = array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    })));
    if (empty($candidate_ids)) {
        return new WP_Error('missing_words', __('No active words were provided.', 'll-tools-text-domain'));
    }

    $candidate_cap = ll_tools_wordset_games_speaking_match_candidate_cap();
    if (count($candidate_ids) > $candidate_cap) {
        return new WP_Error(
            'too_many_candidates',
            sprintf(
                /* translators: %d: maximum candidate word count */
                __('Too many active words were provided. Maximum is %d.', 'll-tools-text-domain'),
                $candidate_cap
            ),
            [
                'candidate_count' => count($candidate_ids),
                'max_candidates' => $candidate_cap,
            ]
        );
    }

    $best_result = null;
    $scored_ids = [];
    $bucket_rank = [
        'wrong' => 0,
        'close' => 1,
        'right' => 2,
    ];

    foreach ($candidate_ids as $candidate_id) {
        $result = ll_tools_wordset_games_score_speaking_transcript($wordset_id, $candidate_id, $transcript, $target_field, 'speaking-stack');
        if (is_wp_error($result)) {
            if ($result->get_error_code() === 'rate_limited') {
                return $result;
            }
            continue;
        }

        $scored_ids[] = $candidate_id;
        if (!is_array($best_result)) {
            $best_result = $result;
            continue;
        }

        $result_score = (float) ($result['score'] ?? 0.0);
        $best_score = (float) ($best_result['score'] ?? 0.0);
        $result_rank = (int) ($bucket_rank[(string) ($result['bucket'] ?? 'wrong')] ?? 0);
        $best_rank = (int) ($bucket_rank[(string) ($best_result['bucket'] ?? 'wrong')] ?? 0);

        if ($result_score > $best_score || ($result_score === $best_score && $result_rank > $best_rank)) {
            $best_result = $result;
        }
    }

    if (!is_array($best_result)) {
        return new WP_Error('no_candidates', __('No playable words were available for matching.', 'll-tools-text-domain'));
    }

    $matched = (string) ($best_result['bucket'] ?? 'wrong') !== 'wrong';

    return array_merge($best_result, [
        'matched' => $matched,
        'candidate_word_ids' => $scored_ids,
        'candidate_count' => count($scored_ids),
    ]);
}

function ll_tools_wordset_games_speaking_busy_error(): WP_Error {
    return new WP_Error('rate_limited', ll_tools_wordset_games_speaking_transcription_rate_limit_message(), [
        'status' => 429,
        'scope' => 'busy',
        'retry_after' => 1,
    ]);
}

/** Lock the two shared counters only for admission. Never hold them over a provider request. */
function ll_tools_wordset_games_reserve_transcription_attempt(): ?WP_Error {
    $uid = get_current_user_id();
    $ip = ll_tools_wordset_games_get_client_ip();
    $leases = [];
    try {
        foreach (['user' => (string) $uid, 'ip' => $ip] as $scope => $identifier) {
            if ($identifier === '') {
                continue;
            }
            $lease = ll_tools_mutation_job_acquire('speaking_quota', $scope . ':' . $identifier);
            if (is_wp_error($lease)) {
                return ll_tools_wordset_games_speaking_busy_error();
            }
            $leases[] = $lease;
            // Discard request-local reads from preflight before checking under the lock.
            if (!wp_using_ext_object_cache()) {
                foreach (['short', 'daily', 'weekly'] as $window) {
                    $key = ll_tools_wordset_games_speaking_transcription_rate_limit_key($scope, $window, $identifier);
                    wp_cache_delete('_transient_' . $key, 'options');
                    wp_cache_delete('_transient_timeout_' . $key, 'options');
                }
            }
        }
        if (!wp_using_ext_object_cache()) {
            wp_cache_delete('notoptions', 'options');
        }
        $status = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($uid, $ip);
        if ($status['limited']) {
            return new WP_Error('rate_limited', $status['message'], [
                'status' => 429,
                'scope' => $status['scope'],
                'retry_after' => $status['retry_after'],
            ]);
        }
        $updated = ll_tools_wordset_games_record_speaking_transcription_attempt($uid, $ip);
        foreach (['user', 'ip'] as $scope) {
            foreach ($status[$scope]['windows'] as $window => $before) {
                if ($before['identifier'] !== '' && $before['limit'] > 0
                    && $updated[$scope]['windows'][$window]['attempts'] <= $before['attempts']) {
                    return ll_tools_wordset_games_speaking_busy_error();
                }
            }
        }
        return null;
    } finally {
        foreach (array_reverse($leases) as $lease) {
            ll_tools_mutation_job_release($lease);
        }
    }
}

function ll_tools_wordset_games_send_speaking_rate_limit_error(WP_Error $error): void {
    $error_data = $error->get_error_data();
    $error_data = is_array($error_data) ? $error_data : [];
    $retry_after = max(0, (int) ($error_data['retry_after'] ?? 0));
    if ($retry_after > 0 && !headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    wp_send_json_error([
        'code' => $error->get_error_code(),
        'message' => $error->get_error_message(),
        'scope' => (string) ($error_data['scope'] ?? ''),
        'retry_after' => $retry_after,
    ], 429);
}

function ll_tools_wordset_games_speaking_transcription_rate_limit_config(): array {
    $config = (array) apply_filters('ll_tools_wordset_games_speaking_transcription_rate_limit_config', [
        'user' => [
            'short' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_limit', 90),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_window', 5 * MINUTE_IN_SECONDS),
            ],
            'daily' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_daily_limit', 1500),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_daily_window', DAY_IN_SECONDS),
            ],
            'weekly' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_weekly_limit', 6000),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_user_weekly_window', 7 * DAY_IN_SECONDS),
            ],
        ],
        'ip' => [
            'short' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_limit', 500),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_window', 10 * MINUTE_IN_SECONDS),
            ],
            'daily' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_daily_limit', 8000),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_daily_window', DAY_IN_SECONDS),
            ],
            'weekly' => [
                'limit' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_weekly_limit', 30000),
                'window' => apply_filters('ll_tools_wordset_games_speaking_transcription_ip_weekly_window', 7 * DAY_IN_SECONDS),
            ],
        ],
    ]);

    $normalize_rule = static function ($rule, int $default_limit, int $default_window): array {
        $rule = is_array($rule) ? $rule : [];
        return [
            'limit' => max(0, (int) ($rule['limit'] ?? $default_limit)),
            'window' => max(MINUTE_IN_SECONDS, (int) ($rule['window'] ?? $default_window)),
        ];
    };

    $normalized = [
        'user' => [
            'short' => $normalize_rule($config['user']['short'] ?? null, 90, 5 * MINUTE_IN_SECONDS),
            'daily' => $normalize_rule($config['user']['daily'] ?? null, 1500, DAY_IN_SECONDS),
            'weekly' => $normalize_rule($config['user']['weekly'] ?? null, 6000, 7 * DAY_IN_SECONDS),
        ],
        'ip' => [
            'short' => $normalize_rule($config['ip']['short'] ?? null, 500, 10 * MINUTE_IN_SECONDS),
            'daily' => $normalize_rule($config['ip']['daily'] ?? null, 8000, DAY_IN_SECONDS),
            'weekly' => $normalize_rule($config['ip']['weekly'] ?? null, 30000, 7 * DAY_IN_SECONDS),
        ],
    ];

    $normalized['user_limit'] = (int) $normalized['user']['short']['limit'];
    $normalized['user_window'] = (int) $normalized['user']['short']['window'];
    $normalized['ip_limit'] = (int) $normalized['ip']['short']['limit'];
    $normalized['ip_window'] = (int) $normalized['ip']['short']['window'];

    return $normalized;
}

function ll_tools_wordset_games_normalize_ip($candidate): string {
    $candidate = trim((string) $candidate);
    if ($candidate === '') {
        return '';
    }

    if (strpos($candidate, ',') !== false) {
        foreach (array_map('trim', explode(',', $candidate)) as $part) {
            $normalized = ll_tools_wordset_games_normalize_ip($part);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        return '';
    }

    $candidate = trim($candidate, "[] \t\n\r\0\x0B");
    if (substr_count($candidate, ':') === 1 && strpos($candidate, '.') !== false) {
        $segments = explode(':', $candidate, 2);
        if (count($segments) === 2 && filter_var($segments[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $candidate = $segments[0];
        }
    }

    return filter_var($candidate, FILTER_VALIDATE_IP) ? $candidate : '';
}

function ll_tools_wordset_games_get_client_ip(): string {
    $candidates = (array) apply_filters('ll_tools_wordset_games_speaking_ip_candidates', [
        isset($_SERVER['REMOTE_ADDR']) ? wp_unslash((string) $_SERVER['REMOTE_ADDR']) : '',
    ]);

    foreach ($candidates as $candidate) {
        $normalized = ll_tools_wordset_games_normalize_ip($candidate);
        if ($normalized !== '') {
            return $normalized;
        }
    }

    return '';
}

function ll_tools_wordset_games_speaking_transcription_rate_limit_key(string $scope, string $window_key, string $identifier): string {
    return 'll_tools_speaking_txn_rl_' . sanitize_key($scope) . '_' . sanitize_key($window_key) . '_' . substr(md5($identifier), 0, 24);
}

function ll_tools_wordset_games_speaking_transcription_rate_limit_bucket(string $scope, string $window_key, string $identifier): array {
    if ($identifier === '') {
        return [
            'attempts' => 0,
            'expires_at' => 0,
        ];
    }

    $stored = get_transient(ll_tools_wordset_games_speaking_transcription_rate_limit_key($scope, $window_key, $identifier));
    if (!is_array($stored)) {
        return [
            'attempts' => max(0, (int) $stored),
            'expires_at' => 0,
        ];
    }

    return [
        'attempts' => max(0, (int) ($stored['attempts'] ?? 0)),
        'expires_at' => max(0, (int) ($stored['expires_at'] ?? 0)),
    ];
}

function ll_tools_wordset_games_get_speaking_transcription_bucket_status(string $scope, string $identifier, array $rules): array {
    $resolved_rules = is_array($rules) ? $rules : [];
    $window_keys = ['short', 'daily', 'weekly'];
    $windows = [];
    $limited_window = '';

    foreach ($window_keys as $window_key) {
        $rule = is_array($resolved_rules[$window_key] ?? null) ? $resolved_rules[$window_key] : [];
        $limit = max(0, (int) ($rule['limit'] ?? 0));
        $window = max(MINUTE_IN_SECONDS, (int) ($rule['window'] ?? MINUTE_IN_SECONDS));
        $bucket = ll_tools_wordset_games_speaking_transcription_rate_limit_bucket($scope, $window_key, $identifier);
        $retry_after = 0;
        if (!empty($bucket['expires_at']) && (int) $bucket['expires_at'] > time()) {
            $retry_after = max(1, (int) $bucket['expires_at'] - time());
        }

        $windows[$window_key] = [
            'scope' => $scope,
            'window_key' => $window_key,
            'identifier' => $identifier,
            'limited' => ($identifier !== '' && $limit > 0 && (int) $bucket['attempts'] >= $limit),
            'attempts' => (int) $bucket['attempts'],
            'limit' => $limit,
            'window' => $window,
            'retry_after' => $retry_after,
        ];

        if ($limited_window === '' && !empty($windows[$window_key]['limited'])) {
            $limited_window = $window_key;
        }
    }

    $limited_status = ($limited_window !== '') ? $windows[$limited_window] : [];

    return [
        'scope' => $scope,
        'identifier' => $identifier,
        'limited' => ($limited_window !== ''),
        'window_key' => $limited_window,
        'attempts' => max(0, (int) ($limited_status['attempts'] ?? 0)),
        'limit' => max(0, (int) ($limited_status['limit'] ?? 0)),
        'window' => max(MINUTE_IN_SECONDS, (int) ($limited_status['window'] ?? MINUTE_IN_SECONDS)),
        'retry_after' => max(0, (int) ($limited_status['retry_after'] ?? 0)),
        'windows' => $windows,
    ];
}

function ll_tools_wordset_games_record_speaking_transcription_bucket_attempt(string $scope, string $window_key, string $identifier, int $window): array {
    if ($identifier === '') {
        return [
            'attempts' => 0,
            'expires_at' => 0,
        ];
    }

    $bucket = ll_tools_wordset_games_speaking_transcription_rate_limit_bucket($scope, $window_key, $identifier);
    $attempts = max(0, (int) ($bucket['attempts'] ?? 0)) + 1;
    // Later attempts must not push an active daily or weekly window forward.
    $now = time();
    $expires_at = $bucket['expires_at'] > $now ? $bucket['expires_at'] : $now + max(MINUTE_IN_SECONDS, $window);

    set_transient(
        ll_tools_wordset_games_speaking_transcription_rate_limit_key($scope, $window_key, $identifier),
        [
            'attempts' => $attempts,
            'expires_at' => $expires_at,
        ],
        $expires_at - $now
    );

    return [
        'attempts' => $attempts,
        'expires_at' => $expires_at,
    ];
}

function ll_tools_wordset_games_reset_speaking_transcription_rate_limit(int $user_id = 0, string $ip = ''): void {
    $config = ll_tools_wordset_games_speaking_transcription_rate_limit_config();
    $window_keys = ['short', 'daily', 'weekly'];
    $uid = max(0, (int) $user_id);
    if ($uid > 0) {
        foreach ($window_keys as $window_key) {
            if (!empty($config['user'][$window_key])) {
                delete_transient(ll_tools_wordset_games_speaking_transcription_rate_limit_key('user', $window_key, (string) $uid));
            }
        }
    }

    $normalized_ip = ($ip !== '') ? ll_tools_wordset_games_normalize_ip($ip) : '';
    if ($normalized_ip !== '') {
        foreach ($window_keys as $window_key) {
            if (!empty($config['ip'][$window_key])) {
                delete_transient(ll_tools_wordset_games_speaking_transcription_rate_limit_key('ip', $window_key, $normalized_ip));
            }
        }
    }
}

function ll_tools_wordset_games_speaking_transcription_rate_limit_message(string $scope = '', string $window_key = ''): string {
    if ($scope === 'ip') {
        if ($window_key === 'daily') {
            return __('The daily speaking limit for this connection has been reached. Please try again tomorrow.', 'll-tools-text-domain');
        }
        if ($window_key === 'weekly') {
            return __('The weekly speaking limit for this connection has been reached. Please try again in a few days.', 'll-tools-text-domain');
        }
        return __('Too many speaking attempts from this connection. Please wait a few minutes and try again.', 'll-tools-text-domain');
    }

    if ($window_key === 'daily') {
        return __('The daily speaking limit for this account has been reached. Please try again tomorrow.', 'll-tools-text-domain');
    }
    if ($window_key === 'weekly') {
        return __('The weekly speaking limit for this account has been reached. Please try again in a few days.', 'll-tools-text-domain');
    }

    return __('Too many speaking attempts in a short time. Please wait a few minutes and try again.', 'll-tools-text-domain');
}

function ll_tools_wordset_games_get_speaking_transcription_rate_limit_status(int $user_id = 0, string $ip = ''): array {
    $config = ll_tools_wordset_games_speaking_transcription_rate_limit_config();
    $uid = max(0, (int) $user_id);
    $normalized_ip = ($ip !== '') ? ll_tools_wordset_games_normalize_ip($ip) : ll_tools_wordset_games_get_client_ip();

    $user_status = ll_tools_wordset_games_get_speaking_transcription_bucket_status(
        'user',
        $uid > 0 ? (string) $uid : '',
        (array) ($config['user'] ?? [])
    );
    $ip_status = ll_tools_wordset_games_get_speaking_transcription_bucket_status(
        'ip',
        $normalized_ip,
        (array) ($config['ip'] ?? [])
    );

    $limited_status = [];
    if (!empty($user_status['limited'])) {
        $limited_status = $user_status;
    } elseif (!empty($ip_status['limited'])) {
        $limited_status = $ip_status;
    }

    return [
        'limited' => !empty($limited_status),
        'scope' => (string) ($limited_status['scope'] ?? ''),
        'window_key' => (string) ($limited_status['window_key'] ?? ''),
        'retry_after' => max(0, (int) ($limited_status['retry_after'] ?? 0)),
        'message' => ll_tools_wordset_games_speaking_transcription_rate_limit_message(
            (string) ($limited_status['scope'] ?? ''),
            (string) ($limited_status['window_key'] ?? '')
        ),
        'user' => $user_status,
        'ip' => $ip_status,
    ];
}

function ll_tools_wordset_games_record_speaking_transcription_attempt(int $user_id = 0, string $ip = ''): array {
    $config = ll_tools_wordset_games_speaking_transcription_rate_limit_config();
    $uid = max(0, (int) $user_id);
    $normalized_ip = ($ip !== '') ? ll_tools_wordset_games_normalize_ip($ip) : ll_tools_wordset_games_get_client_ip();

    foreach (['short', 'daily', 'weekly'] as $window_key) {
        $user_rule = is_array($config['user'][$window_key] ?? null) ? $config['user'][$window_key] : [];
        if ($uid > 0 && (int) ($user_rule['limit'] ?? 0) > 0) {
            ll_tools_wordset_games_record_speaking_transcription_bucket_attempt(
                'user',
                $window_key,
                (string) $uid,
                (int) ($user_rule['window'] ?? MINUTE_IN_SECONDS)
            );
        }

        $ip_rule = is_array($config['ip'][$window_key] ?? null) ? $config['ip'][$window_key] : [];
        if ($normalized_ip !== '' && (int) ($ip_rule['limit'] ?? 0) > 0) {
            ll_tools_wordset_games_record_speaking_transcription_bucket_attempt(
                'ip',
                $window_key,
                $normalized_ip,
                (int) ($ip_rule['window'] ?? MINUTE_IN_SECONDS)
            );
        }
    }

    return ll_tools_wordset_games_get_speaking_transcription_rate_limit_status($uid, $normalized_ip);
}

function ll_tools_wordset_games_record_stt_api_call(int $user_id, int $wordset_id, string $provider, array $args = []): void {
    if (!function_exists('ll_tools_record_server_progress_event')) {
        return;
    }

    $uid = max(0, $user_id);
    if ($uid <= 0) {
        return;
    }

    $word_id = max(0, (int) ($args['word_id'] ?? 0));
    $payload = [
        'source' => 'wordset_speaking_game',
        'provider' => sanitize_key($provider),
        'target_field' => sanitize_key((string) ($args['target_field'] ?? '')),
    ];

    ll_tools_record_server_progress_event($uid, [
        'event_type' => 'stt_api_call',
        'mode' => 'practice',
        'word_id' => $word_id,
        'wordset_id' => max(0, $wordset_id),
        'payload' => $payload,
    ]);
}

function ll_tools_wordset_games_require_speaking_permissions(): void {
    if (!is_user_logged_in()) {
        wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
    }
    if (function_exists('ll_tools_user_study_can_access')) {
        if (!ll_tools_user_study_can_access()) {
            wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
        }
    } elseif (!current_user_can('read')) {
        wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
    }
    check_ajax_referer('ll_user_study', 'nonce');
}

function ll_tools_wordset_games_validate_speaking_wordset_request(): array {
    $wordset_id = isset($_POST['wordset_id']) ? (int) $_POST['wordset_id'] : 0;
    if ($wordset_id <= 0) {
        return [null, new WP_Error('invalid_wordset', __('Invalid word set.', 'll-tools-text-domain'))];
    }

    $wordset_term = get_term($wordset_id, 'wordset');
    if (!($wordset_term instanceof WP_Term) || is_wp_error($wordset_term)) {
        return [null, new WP_Error('invalid_wordset', __('Word set not found.', 'll-tools-text-domain'))];
    }

    if (function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_term)) {
        return [null, new WP_Error('forbidden', __('You do not have permission.', 'll-tools-text-domain'))];
    }
    if (function_exists('ll_tools_user_can_access_wordset_speaking_games') && !ll_tools_user_can_access_wordset_speaking_games($wordset_term, get_current_user_id())) {
        return [null, new WP_Error('forbidden', __('You do not have permission.', 'll-tools-text-domain'))];
    }

    $config = function_exists('ll_tools_get_wordset_speaking_game_config')
        ? ll_tools_get_wordset_speaking_game_config([$wordset_id], true)
        : [];
    if (empty($config['enabled'])) {
        return [null, new WP_Error('speaking_disabled', __('Speaking practice is not enabled for this word set.', 'll-tools-text-domain'))];
    }

    return [$wordset_id, $config];
}

function ll_tools_wordset_games_transcribe_attempt_ajax(): void {
    ll_tools_wordset_games_require_speaking_permissions();

    [$wordset_id, $config_or_error] = ll_tools_wordset_games_validate_speaking_wordset_request();
    if (is_wp_error($config_or_error)) {
        wp_send_json_error([
            'code' => $config_or_error->get_error_code(),
            'message' => $config_or_error->get_error_message(),
        ], 400);
    }

    $config = (array) $config_or_error;
    $provider = sanitize_key((string) ($config['provider'] ?? ''));
    if (!in_array($provider, ['assemblyai', 'hosted_api'], true)) {
        wp_send_json_error([
            'code' => 'provider_unsupported',
            'message' => __('This speaking set is not configured for server-side transcription.', 'll-tools-text-domain'),
        ], 400);
    }

    $rate_limit_status = ll_tools_wordset_games_get_speaking_transcription_rate_limit_status(get_current_user_id());
    if (!empty($rate_limit_status['limited'])) {
        $retry_after = max(0, (int) ($rate_limit_status['retry_after'] ?? 0));
        if ($retry_after > 0 && !headers_sent()) {
            header('Retry-After: ' . $retry_after);
        }

        wp_send_json_error([
            'code' => 'rate_limited',
            'message' => (string) ($rate_limit_status['message'] ?? ll_tools_wordset_games_speaking_transcription_rate_limit_message()),
            'scope' => (string) ($rate_limit_status['scope'] ?? ''),
            'retry_after' => $retry_after,
        ], 429);
    }

    if (empty($_FILES['audio']) || !is_array($_FILES['audio']) || empty($_FILES['audio']['tmp_name'])) {
        wp_send_json_error([
            'code' => 'missing_audio',
            'message' => __('Missing audio file.', 'll-tools-text-domain'),
        ], 400);
    }

    $upload_validation = ll_tools_validate_recording_upload_file((array) $_FILES['audio']);
    if (empty($upload_validation['valid'])) {
        wp_send_json_error([
            'code' => 'invalid_audio',
            'message' => (string) ($upload_validation['error'] ?? __('Invalid audio upload.', 'll-tools-text-domain')),
        ], (int) ($upload_validation['status'] ?? 400));
    }

    $error = ll_tools_wordset_games_reserve_transcription_attempt();
    if (is_wp_error($error)) {
        ll_tools_wordset_games_send_speaking_rate_limit_error($error);
    }

    $text = '';
    if ($provider === 'assemblyai') {
        if (!function_exists('ll_tools_assemblyai_transcribe_audio_file')) {
            wp_send_json_error([
                'code' => 'assemblyai_unavailable',
                'message' => __('AssemblyAI integration is not available.', 'll-tools-text-domain'),
            ], 500);
        }

        $assemblyai_request = is_array($config['assemblyai_request'] ?? null)
            ? $config['assemblyai_request']
            : [];
        $language_code = sanitize_key((string) ($assemblyai_request['language_code'] ?? ''));
        ll_tools_wordset_games_record_stt_api_call(get_current_user_id(), $wordset_id, $provider, [
            'word_id' => isset($_POST['word_id']) ? (int) $_POST['word_id'] : 0,
            'target_field' => (string) ($config['target'] ?? 'recording_text'),
        ]);
        $result = ll_tools_assemblyai_transcribe_audio_file((string) $_FILES['audio']['tmp_name'], $language_code, $assemblyai_request);
        if (is_wp_error($result)) {
            wp_send_json_error([
                'code' => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ], 400);
        }

        $text = trim((string) ($result['text'] ?? ''));
    } else {
        $service = function_exists('ll_tools_get_wordset_transcription_service_config')
            ? ll_tools_get_wordset_transcription_service_config([$wordset_id], true)
            : [];
        $endpoint = trim((string) ($service['local_endpoint'] ?? ''));
        $token = function_exists('ll_tools_get_wordset_transcription_api_token')
            ? ll_tools_get_wordset_transcription_api_token([$wordset_id], true)
            : '';
        $word_id = isset($_POST['word_id']) ? (int) $_POST['word_id'] : 0;
        $word_title = isset($_POST['word_title']) ? sanitize_text_field(wp_unslash((string) $_POST['word_title'])) : '';
        $target_field = (($service['target_field'] ?? '') === 'recording_ipa') ? 'recording_ipa' : 'recording_text';
        ll_tools_wordset_games_record_stt_api_call(get_current_user_id(), $wordset_id, $provider, [
            'word_id' => $word_id,
            'target_field' => $target_field,
        ]);
        $result = ll_tools_remote_stt_transcribe_audio_file($endpoint, (string) $_FILES['audio']['tmp_name'], [
            'token' => $token,
            'filename' => sanitize_file_name((string) ($_FILES['audio']['name'] ?? 'speaking-attempt.webm')),
            'fields' => [
                'wordset_id' => (string) $wordset_id,
                'word_id' => $word_id > 0 ? (string) $word_id : '',
                'word_title' => $word_title,
                'recording_type' => 'speaking_attempt',
                'target_field' => $target_field,
            ],
        ]);
        if (is_wp_error($result)) {
            wp_send_json_error([
                'code' => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ], 400);
        }

        $text = trim((string) ($result['transcript'] ?? ''));
    }

    $normalize_target_field = sanitize_key((string) ($config['target'] ?? 'recording_text'));
    $normalize_language_code = ($normalize_target_field === 'recording_ipa')
        ? ''
        : ll_tools_wordset_games_get_text_comparison_language_code($wordset_id);
    $text = ll_tools_wordset_games_prepare_stt_result_text($text, $normalize_target_field, $normalize_language_code);

    wp_send_json_success([
        'wordset_id' => $wordset_id,
        'provider' => $provider,
        'status' => 'completed',
        'transcript' => $text,
        'text' => $text,
        'assemblyai_profile' => (string) ($config['assemblyai_profile'] ?? ''),
        'normalized_transcript' => ll_tools_wordset_games_normalize_speaking_text($text, $normalize_target_field, $normalize_language_code),
    ]);
}
add_action('wp_ajax_ll_wordset_speaking_game_transcribe_attempt', 'll_tools_wordset_games_transcribe_attempt_ajax');

function ll_tools_wordset_games_score_attempt_ajax(): void {
    ll_tools_wordset_games_require_speaking_permissions();

    [$wordset_id, $config_or_error] = ll_tools_wordset_games_validate_speaking_wordset_request();
    if (is_wp_error($config_or_error)) {
        wp_send_json_error([
            'code' => $config_or_error->get_error_code(),
            'message' => $config_or_error->get_error_message(),
        ], 400);
    }

    $word_id = isset($_POST['word_id']) ? (int) $_POST['word_id'] : 0;
    $transcript = isset($_POST['transcript']) ? wp_unslash((string) $_POST['transcript']) : '';
    if ($word_id <= 0 || trim($transcript) === '') {
        wp_send_json_error([
            'code' => 'missing_data',
            'message' => __('Missing word or transcript.', 'll-tools-text-domain'),
        ], 400);
    }

    $target_field = sanitize_key((string) ($_POST['target_field'] ?? ''));
    $result = ll_tools_wordset_games_score_speaking_transcript($wordset_id, $word_id, $transcript, $target_field);
    if (is_wp_error($result)) {
        if ($result->get_error_code() === 'rate_limited') {
            ll_tools_wordset_games_send_speaking_rate_limit_error($result);
        }
        wp_send_json_error([
            'code' => $result->get_error_code(),
            'message' => $result->get_error_message(),
        ], 400);
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_ll_wordset_speaking_game_score_attempt', 'll_tools_wordset_games_score_attempt_ajax');

function ll_tools_wordset_games_match_attempt_ajax(): void {
    ll_tools_wordset_games_require_speaking_permissions();

    [$wordset_id, $config_or_error] = ll_tools_wordset_games_validate_speaking_wordset_request();
    if (is_wp_error($config_or_error)) {
        wp_send_json_error([
            'code' => $config_or_error->get_error_code(),
            'message' => $config_or_error->get_error_message(),
        ], 400);
    }

    $transcript = isset($_POST['transcript']) ? wp_unslash((string) $_POST['transcript']) : '';
    $word_ids = isset($_POST['word_ids']) ? (array) $_POST['word_ids'] : [];
    if (trim($transcript) === '' || empty($word_ids)) {
        wp_send_json_error([
            'code' => 'missing_data',
            'message' => __('Missing active words or transcript.', 'll-tools-text-domain'),
        ], 400);
    }

    $target_field = sanitize_key((string) ($_POST['target_field'] ?? ''));
    $candidate_count = count(array_values(array_unique(array_filter(array_map('intval', $word_ids), static function (int $word_id): bool {
        return $word_id > 0;
    }))));
    $candidate_cap = ll_tools_wordset_games_speaking_match_candidate_cap();
    if ($candidate_count > $candidate_cap) {
        wp_send_json_error([
            'code' => 'too_many_candidates',
            'message' => sprintf(
                /* translators: %d: maximum candidate word count */
                __('Too many active words were provided. Maximum is %d.', 'll-tools-text-domain'),
                $candidate_cap
            ),
            'candidate_count' => $candidate_count,
            'max_candidates' => $candidate_cap,
        ], 400);
    }

    $result = ll_tools_wordset_games_score_best_speaking_match($wordset_id, $word_ids, $transcript, $target_field);
    if (is_wp_error($result)) {
        if ($result->get_error_code() === 'rate_limited') {
            ll_tools_wordset_games_send_speaking_rate_limit_error($result);
        }
        $error_data = $result->get_error_data();
        $error_data = is_array($error_data) ? $error_data : [];
        wp_send_json_error([
            'code' => $result->get_error_code(),
            'message' => $result->get_error_message(),
            'candidate_count' => (int) ($error_data['candidate_count'] ?? 0),
            'max_candidates' => (int) ($error_data['max_candidates'] ?? 0),
        ], 400);
    }

    wp_send_json_success($result);
}
add_action('wp_ajax_ll_wordset_speaking_game_match_attempt', 'll_tools_wordset_games_match_attempt_ajax');

function ll_tools_wordset_games_validate_catalog_request(bool $is_launch = false): array {
    $wordset_id = isset($_POST['wordset_id']) ? (int) $_POST['wordset_id'] : 0;
    if ($wordset_id <= 0) {
        wp_send_json_error(['message' => __('Invalid word set.', 'll-tools-text-domain')], 400);
    }
    if (is_user_logged_in()) {
        if (!ll_tools_user_study_can_access()) {
            wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
        }
        check_ajax_referer('ll_user_study', 'nonce');
    } else {
        if ($is_launch && !ll_tools_wordset_games_guest_can_play(sanitize_key(wp_unslash($_POST['game_slug'] ?? '')), $wordset_id)) {
            wp_send_json_error(['message' => __('Login required.', 'll-tools-text-domain')], 401);
        }
        if (!check_ajax_referer('ll_wordset_guest_games_' . $wordset_id, 'nonce', false)) {
            wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
        }
    }

    $wordset_term = get_term($wordset_id, 'wordset');
    if (!($wordset_term instanceof WP_Term) || is_wp_error($wordset_term)) {
        wp_send_json_error(['message' => __('Word set not found.', 'll-tools-text-domain')], 404);
    }
    if (function_exists('ll_tools_user_can_view_wordset') && !ll_tools_user_can_view_wordset($wordset_term)) {
        wp_send_json_error(['message' => __('You do not have permission.', 'll-tools-text-domain')], 403);
    }

    return [$wordset_id, $wordset_term];
}

function ll_tools_wordset_games_send_lineup_source_incomplete_error(): void {
    $retry_after = max(1, min(60, (int) apply_filters(
        'll_tools_wordset_games_lineup_source_incomplete_retry_after',
        2
    )));
    if (!headers_sent()) {
        header('Retry-After: ' . $retry_after);
    }

    wp_send_json_error([
        'code' => 'source_incomplete',
        'message' => __('Game is unavailable right now.', 'll-tools-text-domain'),
        'retryable' => true,
        'retry_after' => $retry_after,
        'game_slug' => 'line-up',
    ], 503);
}

function ll_tools_wordset_games_build_launch_entry(
    string $slug,
    int $wordset_id,
    int $user_id = 0,
    array $recent_word_ids = [],
    ?array $cycle_word_ids = null
): ?array {
    $slug = sanitize_key($slug);
    $uid = (int) ($user_id ?: get_current_user_id());
    $cards = ll_tools_wordset_games_shell_catalog($slug === 'speaking-stack', $uid, $wordset_id);
    if (ll_tools_is_young_child_profile($uid) && !isset($cards[$slug])) {
        return null;
    }
    if (in_array($slug, ['hungry-monsters', 'dragon-hatchery'], true)) {
        if (!isset($cards[$slug])) { return null; }
        $course = $slug === 'hungry-monsters'
            ? ll_tools_course_picture_game_term($wordset_id) : ll_tools_bingol_picture_game_term($wordset_id);
        if ($course) {
            return ll_tools_bingol_picture_game_entries($course, $uid, [$slug => $cards[$slug]], true)[$slug] ?? null;
        }
    }
    if (in_array($slug, ['frog-pond', 'dragon-hatchery'], true)) {
        $starter = ll_tools_wordset_games_picture_starter($wordset_id);
        if ($starter) {
            $pool = ll_tools_wordset_games_picture_pool($wordset_id, $uid, $starter, true);
            return ll_tools_wordset_games_bubble_catalog_entry($cards[$slug], $pool, true);
        }
    }

    if (in_array($slug, ['space-shooter', 'bubble-pop', 'frog-pond'], true)) {
        $pool_slug = $slug === 'frog-pond' ? 'bubble-pop' : $slug;
        $launch_pool = ll_tools_wordset_games_build_practice_launch_pool($wordset_id, $uid, $pool_slug, null, $recent_word_ids, $cycle_word_ids);
        if ($slug === 'frog-pond') {
            $launch_pool = ll_tools_wordset_games_frog_pool($wordset_id, $uid, $launch_pool, true);
        }
        $minimum = (int) ($launch_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
        $available_count = (int) ($launch_pool['available_word_count'] ?? 0);
        $launch_word_cap = $slug === 'space-shooter'
            ? ll_tools_wordset_games_space_shooter_launch_word_cap()
            : ll_tools_wordset_games_bubble_pop_launch_word_cap();

        return $cards[$slug] + [
            'minimum_word_count' => $minimum,
            'available_word_count' => $available_count,
            'launch_word_cap' => (int) ($launch_pool['launch_word_cap'] ?? max($minimum, $launch_word_cap)),
            'launch_word_count' => count((array) ($launch_pool['words'] ?? [])),
            'launchable' => !empty($launch_pool['launchable']),
            'reason_code' => $available_count >= $minimum ? '' : 'not_enough_words',
            'category_ids' => isset($launch_pool['category_ids']) && is_array($launch_pool['category_ids']) ? $launch_pool['category_ids'] : [],
            'words' => isset($launch_pool['words']) && is_array($launch_pool['words']) ? $launch_pool['words'] : [],
        ] + array_intersect_key($launch_pool, ['bubble_cycle' => true]);
    }

    if ($slug === 'unscramble') {
        $unscramble_pool = ll_tools_wordset_games_build_unscramble_pool($wordset_id, $uid);
        $available_count = (int) ($unscramble_pool['available_word_count'] ?? 0);
        if ($available_count <= 0) {
            return null;
        }

        return $cards[$slug] + [
            'minimum_word_count' => (int) ($unscramble_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()),
            'available_word_count' => $available_count,
            'minimum_tile_count' => ll_tools_wordset_games_unscramble_min_tile_count(),
            'maximum_tile_count' => ll_tools_wordset_games_unscramble_max_tile_count(),
            'maximum_unit_count' => ll_tools_wordset_games_unscramble_max_unit_count(),
            'launch_word_cap' => (int) ($unscramble_pool['launch_word_cap'] ?? ll_tools_wordset_games_unscramble_launch_word_cap()),
            'launch_word_count' => (int) ($unscramble_pool['launch_word_count'] ?? 0),
            'launchable' => $available_count >= (int) ($unscramble_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count()),
            'reason_code' => $available_count >= (int) ($unscramble_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count())
                ? ''
                : 'not_enough_words',
            'category_ids' => isset($unscramble_pool['category_ids']) && is_array($unscramble_pool['category_ids']) ? $unscramble_pool['category_ids'] : [],
            'words' => isset($unscramble_pool['words']) && is_array($unscramble_pool['words']) ? $unscramble_pool['words'] : [],
        ];
    }

    if ($slug === 'line-up') {
        $lineup_pool = ll_tools_wordset_games_build_lineup_pool($wordset_id, $uid);
        $available_sequence_count = (int) ($lineup_pool['available_sequence_count'] ?? 0);
        $enabled_category_count = (int) ($lineup_pool['enabled_category_count'] ?? 0);
        $source_complete = !array_key_exists('source_complete', $lineup_pool)
            || !empty($lineup_pool['source_complete']);
        if ($source_complete && $available_sequence_count <= 0 && $enabled_category_count <= 0) {
            return null;
        }

        return $cards[$slug] + [
            'minimum_word_count' => 1,
            'minimum_sequence_count' => 1,
            'minimum_sequence_length' => (int) ($lineup_pool['minimum_sequence_length'] ?? ll_tools_wordset_games_lineup_min_sequence_length()),
            'available_word_count' => $available_sequence_count,
            'available_sequence_count' => $available_sequence_count,
            'available_sequence_count_is_exact' => $source_complete
                && !empty($lineup_pool['available_sequence_count_is_exact']),
            'enabled_category_count' => $enabled_category_count,
            'launch_word_cap' => (int) ($lineup_pool['launch_sequence_cap'] ?? ll_tools_wordset_games_lineup_launch_sequence_cap()),
            'launch_sequence_cap' => (int) ($lineup_pool['launch_sequence_cap'] ?? ll_tools_wordset_games_lineup_launch_sequence_cap()),
            'launch_word_count' => (int) ($lineup_pool['launch_sequence_count'] ?? 0),
            'launch_sequence_count' => (int) ($lineup_pool['launch_sequence_count'] ?? 0),
            'sequence_word_cap' => (int) ($lineup_pool['sequence_word_cap'] ?? ll_tools_wordset_games_lineup_launch_word_cap()),
            'launchable' => $source_complete && $available_sequence_count > 0,
            'source_complete' => $source_complete,
            'retryable' => !$source_complete && !empty($lineup_pool['retryable']),
            'source_operation' => sanitize_key((string) ($lineup_pool['source_operation'] ?? '')),
            'reason_code' => $source_complete && $available_sequence_count > 0
                ? ''
                : (string) ($lineup_pool['reason_code'] ?? 'lineup_not_configured'),
            'category_ids' => isset($lineup_pool['category_ids']) && is_array($lineup_pool['category_ids']) ? $lineup_pool['category_ids'] : [],
            'sequences' => isset($lineup_pool['sequences']) && is_array($lineup_pool['sequences']) ? $lineup_pool['sequences'] : [],
        ];
    }

    if ($slug === 'speaking-practice') {
        $speaking_pool = ll_tools_wordset_games_build_speaking_launch_pool($wordset_id, $uid, 'speaking-practice', false);
        if (empty($speaking_pool['enabled']) || empty($speaking_pool['service_enabled'])) {
            return null;
        }

        $available_words = isset($speaking_pool['words']) && is_array($speaking_pool['words'])
            ? array_values(array_filter($speaking_pool['words'], 'is_array'))
            : [];
        $minimum = (int) ($speaking_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
        $available_count = (int) ($speaking_pool['available_word_count'] ?? count($available_words));
        $launch_word_cap = (int) ($speaking_pool['launch_word_cap'] ?? ll_tools_wordset_games_speaking_practice_launch_word_cap());
        $launch_words = $available_words;

        return [
            'slug' => 'speaking-practice',
            'title' => __('Speaking Practice', 'll-tools-text-domain'),
            'description' => __('Say the word aloud. Compare what you said to the target text.', 'll-tools-text-domain'),
            'minimum_word_count' => $minimum,
            'available_word_count' => $available_count,
            'launch_word_cap' => $launch_word_cap,
            'launch_word_count' => (int) ($speaking_pool['launch_word_count'] ?? count($launch_words)),
            'launchable' => $available_count >= $minimum,
            'reason_code' => $available_count >= $minimum
                ? ''
                : (!empty($speaking_pool['reason_code']) ? (string) ($speaking_pool['reason_code']) : 'not_enough_words'),
            'category_ids' => isset($speaking_pool['category_ids']) && is_array($speaking_pool['category_ids']) ? $speaking_pool['category_ids'] : [],
            'words' => $launch_words,
            'target_field' => (string) ($speaking_pool['target_field'] ?? ''),
            'target_label' => (string) ($speaking_pool['target_label'] ?? ''),
            'provider' => (string) ($speaking_pool['provider'] ?? ''),
            'provider_label' => (string) ($speaking_pool['provider_label'] ?? ''),
            'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($speaking_pool['provider'] ?? ''), (string) ($speaking_pool['local_endpoint'] ?? '')),
        ];
    }

    if ($slug === 'speaking-stack') {
        $speaking_stack_pool = ll_tools_wordset_games_build_speaking_launch_pool($wordset_id, $uid, 'speaking-stack', true);
        if (empty($speaking_stack_pool['enabled']) || empty($speaking_stack_pool['service_enabled'])) {
            return null;
        }

        $available_words = isset($speaking_stack_pool['words']) && is_array($speaking_stack_pool['words'])
            ? array_values(array_filter($speaking_stack_pool['words'], 'is_array'))
            : [];
        $minimum = (int) ($speaking_stack_pool['minimum_word_count'] ?? ll_tools_wordset_games_min_word_count());
        $available_count = (int) ($speaking_stack_pool['available_word_count'] ?? count($available_words));
        $launch_word_cap = (int) ($speaking_stack_pool['launch_word_cap'] ?? ll_tools_wordset_games_speaking_stack_launch_word_cap());
        $launch_words = $available_words;

        return $cards[$slug] + [
            'minimum_word_count' => $minimum,
            'available_word_count' => $available_count,
            'launch_word_cap' => $launch_word_cap,
            'launch_word_count' => (int) ($speaking_stack_pool['launch_word_count'] ?? count($launch_words)),
            'launchable' => $available_count >= $minimum,
            'reason_code' => $available_count >= $minimum
                ? ''
                : (!empty($speaking_stack_pool['reason_code']) ? (string) ($speaking_stack_pool['reason_code']) : 'not_enough_words'),
            'category_ids' => isset($speaking_stack_pool['category_ids']) && is_array($speaking_stack_pool['category_ids']) ? $speaking_stack_pool['category_ids'] : [],
            'words' => $launch_words,
            'target_field' => (string) ($speaking_stack_pool['target_field'] ?? ''),
            'target_label' => (string) ($speaking_stack_pool['target_label'] ?? ''),
            'provider' => (string) ($speaking_stack_pool['provider'] ?? ''),
            'provider_label' => (string) ($speaking_stack_pool['provider_label'] ?? ''),
            'local_endpoint' => ll_tools_wordset_games_public_local_endpoint((string) ($speaking_stack_pool['provider'] ?? ''), (string) ($speaking_stack_pool['local_endpoint'] ?? '')),
        ];
    }

    return null;
}

function ll_tools_wordset_games_bootstrap_ajax(): void {
    [$wordset_id] = ll_tools_wordset_games_validate_catalog_request();
    $lesson = ll_tools_wordset_games_requested_category($_POST);
    $include_native_speaking = $lesson === null && ($_POST['browser_speaking_only'] ?? '') !== '1';
    $games = $lesson === null
        ? ll_tools_wordset_games_build_catalog($wordset_id, get_current_user_id(), false, null, $include_native_speaking)
        : ll_tools_wordset_games_lesson_catalog($wordset_id, get_current_user_id(), $lesson);
    $lineup_entry = isset($games['line-up']) && is_array($games['line-up']) ? $games['line-up'] : null;
    if (is_array($lineup_entry) && array_key_exists('source_complete', $lineup_entry) && empty($lineup_entry['source_complete'])) {
        ll_tools_wordset_games_send_lineup_source_incomplete_error();
    }

    wp_send_json_success([
        'wordset_id' => $wordset_id,
        'games' => $games,
        'speaking_hidden_notice' => $include_native_speaking ? ll_tools_wordset_games_get_speaking_hidden_notice($wordset_id, get_current_user_id()) : [],
    ]);
}
add_action('wp_ajax_ll_wordset_games_bootstrap', 'll_tools_wordset_games_bootstrap_ajax');
add_action('wp_ajax_nopriv_ll_wordset_games_bootstrap', 'll_tools_wordset_games_bootstrap_ajax');

/** The client history ranks already authorized candidates. Malformed hints are ignored. */
function ll_tools_wordset_games_parse_bubble_recent_word_ids($raw): array {
    $limit = LL_TOOLS_BUBBLE_POP_RECENT_WORD_LIMIT;
    if (!is_string($raw) || strlen($raw) > $limit * 20 || substr_count($raw, ',') >= $limit) {
        return [];
    }

    $ids = [];
    foreach (explode(',', $raw) as $token) {
        if (!ctype_digit($token)) { continue; }

        $id = filter_var($token, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id !== false) { $ids[$id] = $id; }
    }
    return array_values($ids);
}

/** A malformed cycle must never look like an empty cycle. */
function ll_tools_wordset_games_parse_bubble_cycle_word_ids($raw): ?array {
    $limit = LL_TOOLS_BUBBLE_POP_CYCLE_WORD_LIMIT;
    if (!is_string($raw) || strlen($raw) > $limit * 20 || substr_count($raw, ',') >= $limit) {
        return null;
    }
    if ($raw === '') {
        return [];
    }

    $ids = [];
    foreach (explode(',', $raw) as $token) {
        if (!ctype_digit($token)) {
            return null;
        }
        $id = filter_var($token, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return null;
        }
        $ids[$id] = $id;
    }
    return array_values($ids);
}

function ll_tools_wordset_games_launch_ajax(): void {
    [$wordset_id] = ll_tools_wordset_games_validate_catalog_request(true);

    $game_slug = isset($_POST['game_slug']) ? sanitize_key(wp_unslash((string) $_POST['game_slug'])) : '';
    if ($game_slug === '') {
        wp_send_json_error(['message' => __('Invalid game.', 'll-tools-text-domain')], 400);
    }

    if ($game_slug === 'speaking-practice') {
        wp_send_json_error(['message' => __('Speaking practice is now part of Self Check.', 'll-tools-text-domain')], 404);
    }

    $user_id = get_current_user_id();
    $recent_word_ids = $game_slug === 'bubble-pop' && $user_id > 0
        ? ll_tools_wordset_games_parse_bubble_recent_word_ids($_POST['bubble_recent_word_ids'] ?? null)
        : [];
    $cycle_word_ids = null;
    if (in_array($game_slug, ['bubble-pop', 'space-shooter'], true) && $user_id > 0 && array_key_exists('bubble_cycle_word_ids', $_POST)) {
        $cycle_word_ids = ll_tools_wordset_games_parse_bubble_cycle_word_ids($_POST['bubble_cycle_word_ids']);
        if ($cycle_word_ids === null) {
            wp_send_json_error([
                'code' => 'invalid_bubble_cycle',
                'message' => __('Game is unavailable right now.', 'll-tools-text-domain'),
            ], 400);
        }
    }
    $lesson = ll_tools_wordset_games_requested_category($_POST);
    $entry = $lesson === null
        ? ll_tools_wordset_games_build_launch_entry($game_slug, $wordset_id, $user_id, $recent_word_ids, $cycle_word_ids)
        : (ll_tools_wordset_games_lesson_catalog(
            $wordset_id, $user_id, $lesson, $game_slug, $recent_word_ids, $cycle_word_ids
        )[$game_slug] ?? null);
    if (!is_array($entry)) {
        wp_send_json_error(['message' => __('Game is unavailable right now.', 'll-tools-text-domain')], 404);
    }
    if (
        $game_slug === 'line-up'
        && array_key_exists('source_complete', $entry)
        && empty($entry['source_complete'])
    ) {
        ll_tools_wordset_games_send_lineup_source_incomplete_error();
    }
    if (isset($entry['bubble_cycle'])) {
        $cycle = $entry['bubble_cycle'];
        if (!$cycle['source_complete']) {
            wp_send_json_error([
                'code' => 'source_incomplete',
                'retryable' => true,
                'game_slug' => $game_slug,
                'message' => __('Game is unavailable right now.', 'll-tools-text-domain'),
            ], 503);
        }
        unset($entry['bubble_cycle']);
        $entry['bubble_cycle_remaining'] = $cycle['remaining'];
        $entry['bubble_cycle_candidate_ids'] = $cycle['candidate_ids'];
    }

    if (!empty($entry['words']) && is_array($entry['words'])) {
        $entry['words'] = ll_tools_simple_quiz_picture_rows($entry['words'], [$wordset_id]);
    }
    wp_send_json_success([
        'wordset_id' => $wordset_id,
        'game' => $entry,
    ]);
}
add_action('wp_ajax_ll_wordset_games_launch', 'll_tools_wordset_games_launch_ajax');
add_action('wp_ajax_nopriv_ll_wordset_games_launch', 'll_tools_wordset_games_launch_ajax');
