<?php
// /templates/content-lesson-template.php
if (!defined('WPINC')) { die; }

$ll_content_lesson_access_denied = false;
if (is_singular('ll_content_lesson') && function_exists('ll_tools_get_content_lesson_wordset_id')) {
    $preflight_post_id = (int) get_queried_object_id();
    if ($preflight_post_id > 0) {
        $preflight_is_corpus_text = function_exists('ll_tools_content_lesson_is_corpus_text')
            && ll_tools_content_lesson_is_corpus_text($preflight_post_id);
        $preflight_wordset_id = ll_tools_get_content_lesson_wordset_id($preflight_post_id);
        $can_view_wordset = $preflight_wordset_id > 0
            && (!function_exists('ll_tools_user_can_view_wordset') || ll_tools_user_can_view_wordset($preflight_wordset_id));
        if (!$preflight_is_corpus_text && !$can_view_wordset) {
            $ll_content_lesson_access_denied = true;
            $wp_query = $GLOBALS['wp_query'] ?? null;
            if ($wp_query instanceof WP_Query) {
                $wp_query->set_404();
            } elseif (is_object($wp_query)) {
                $wp_query->is_404 = true;
            }
            status_header(404);
            nocache_headers();
        }
    }
}

get_header();

if ($ll_content_lesson_access_denied) {
    echo '<main class="ll-content-lesson-page"><div class="ll-content-lesson-empty">';
    echo esc_html__('Lesson not found.', 'll-tools-text-domain');
    echo '</div></main>';
    get_footer();
    return;
}

if (!have_posts()) {
    echo '<main class="ll-content-lesson-page"><div class="ll-content-lesson-empty">';
    echo esc_html__('Lesson not found.', 'll-tools-text-domain');
    echo '</div></main>';
    get_footer();
    return;
}

the_post();

$lesson_id = (int) get_the_ID();
if (post_password_required($lesson_id)) {
    echo '<main class="ll-content-lesson-page">' . get_the_password_form() . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    get_footer();
    return;
}
$wordset = function_exists('ll_tools_get_content_lesson_wordset_term')
    ? ll_tools_get_content_lesson_wordset_term($lesson_id)
    : null;
$wordset_id = ($wordset instanceof WP_Term) ? (int) $wordset->term_id : 0;
$wordset_name = ($wordset instanceof WP_Term)
    ? (function_exists('ll_tools_get_wordset_display_name') ? ll_tools_get_wordset_display_name($wordset) : (string) $wordset->name)
    : '';
$wordset_url = ($wordset instanceof WP_Term && function_exists('ll_tools_get_wordset_page_view_url'))
    ? (string) ll_tools_get_wordset_page_view_url($wordset)
    : (($wordset instanceof WP_Term && $wordset->slug !== '') ? trailingslashit(home_url($wordset->slug)) : '');
$lesson_kind = function_exists('ll_tools_get_content_lesson_kind')
    ? ll_tools_get_content_lesson_kind($lesson_id)
    : 'standard';
$is_corpus_text = $lesson_kind === 'corpus_text';
$is_article = $lesson_kind === 'article';
$is_cloze = $lesson_kind === 'cloze';
$corpus_collection_link = ($is_corpus_text && function_exists('ll_tools_get_corpus_text_collection_link'))
    ? ll_tools_get_corpus_text_collection_link($lesson_id)
    : ['url' => '', 'label' => ''];
$corpus_collection_url = isset($corpus_collection_link['url']) ? (string) $corpus_collection_link['url'] : '';
$corpus_collection_label = isset($corpus_collection_link['label']) ? (string) $corpus_collection_link['label'] : '';
$media_type = function_exists('ll_tools_get_content_lesson_media_type')
    ? ll_tools_get_content_lesson_media_type($lesson_id)
    : 'audio';
$media_url = function_exists('ll_tools_get_content_lesson_media_url')
    ? ll_tools_get_content_lesson_media_url($lesson_id)
    : '';
$cues = function_exists('ll_tools_get_content_lesson_cues')
    ? ll_tools_get_content_lesson_cues($lesson_id)
    : [];
$related_vocab_items = !$is_cloze && function_exists('ll_tools_get_content_lesson_related_vocab_items')
    ? ll_tools_get_content_lesson_related_vocab_items($lesson_id)
    : [];
$lesson_title = get_the_title();
$lesson_title_id = 'll-content-lesson-title-' . $lesson_id;
$lesson_excerpt = has_excerpt() ? get_the_excerpt() : '';
if (function_exists('ll_tools_get_lesson_display_title')) {
    $lesson_title = ll_tools_get_lesson_display_title($lesson_id, ['fallback' => (string) $lesson_title]);
}
if (function_exists('ll_tools_get_lesson_display_excerpt')) {
    $lesson_excerpt = ll_tools_get_lesson_display_excerpt($lesson_id, (string) $lesson_excerpt);
}
$print_source_url = ($is_corpus_text && function_exists('ll_tools_get_content_lesson_print_source_url'))
    ? ll_tools_get_content_lesson_print_source_url($lesson_id)
    : '';
$media_label = function_exists('ll_tools_content_lesson_media_label')
    ? ll_tools_content_lesson_media_label($is_corpus_text ? 'text' : $media_type, $lesson_kind)
    : ($is_article
        ? __('Article lesson', 'll-tools-text-domain')
        : (($media_type === 'video') ? __('Video lesson', 'll-tools-text-domain') : __('Audio lesson', 'll-tools-text-domain')));
$show_media_stage = !$is_cloze && !$is_article && (!$is_corpus_text || $media_url !== '' || !empty($cues));
$youtube_id = $media_type === 'video' ? ll_tools_content_lesson_youtube_id($media_url) : null;
$cue_json = wp_json_encode($cues);
$cue_json = is_string($cue_json) ? $cue_json : '[]';
$format_ms = static function (int $ms): string {
    $seconds_total = max(0, (int) floor($ms / 1000));
    $hours = (int) floor($seconds_total / 3600);
    $minutes = (int) floor(($seconds_total % 3600) / 60);
    $seconds = $seconds_total % 60;

    if ($hours > 0) {
        return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
    }

    return sprintf('%02d:%02d', $minutes, $seconds);
};
?>
<main class="ll-content-lesson-page<?php
    echo $is_corpus_text
        ? ' ll-content-lesson-page--corpus-text'
        : ($is_article ? ' ll-content-lesson-page--article' : '');
?>" data-ll-content-lesson>
    <header class="ll-content-lesson-hero">
        <div class="ll-content-lesson-hero__top">
            <?php if ($is_corpus_text && $corpus_collection_url !== '') : ?>
                <a class="ll-content-lesson-back ll-content-lesson-back--corpus" href="<?php echo esc_url($corpus_collection_url); ?>" aria-label="<?php echo esc_attr(sprintf(__('Back to %s', 'll-tools-text-domain'), $corpus_collection_label !== '' ? $corpus_collection_label : __('Texts', 'll-tools-text-domain'))); ?>">
                    <span class="ll-content-lesson-back__icon ll-vocab-lesson-back__icon" aria-hidden="true">
                        <svg viewBox="0 0 16 16" focusable="false" aria-hidden="true">
                            <path d="M9.8 3.2L5 8l4.8 4.8" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <span class="ll-content-lesson-back__label"><?php echo esc_html($corpus_collection_label !== '' ? $corpus_collection_label : __('Texts', 'll-tools-text-domain')); ?></span>
                </a>
            <?php elseif (!$is_corpus_text && $wordset_url !== '') : ?>
                <a class="ll-content-lesson-back ll-vocab-lesson-back" href="<?php echo esc_url($wordset_url); ?>" aria-label="<?php echo esc_attr(sprintf(__('Back to %s', 'll-tools-text-domain'), $wordset_name !== '' ? $wordset_name : __('Word set', 'll-tools-text-domain'))); ?>">
                    <span class="ll-content-lesson-back__icon ll-vocab-lesson-back__icon" aria-hidden="true">
                        <svg viewBox="0 0 16 16" focusable="false" aria-hidden="true">
                            <path d="M9.8 3.2L5 8l4.8 4.8" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </span>
                    <span class="ll-content-lesson-back__label"><?php echo esc_html($wordset_name !== '' ? $wordset_name : __('Word set', 'll-tools-text-domain')); ?></span>
                </a>
            <?php endif; ?>
            <?php if (!$is_corpus_text) : ?>
                <span class="ll-content-lesson-pill"><?php echo esc_html($media_label); ?></span>
            <?php endif; ?>
        </div>
        <div class="ll-content-lesson-hero__content">
            <h1 class="ll-content-lesson-title" id="<?php echo esc_attr($lesson_title_id); ?>"><?php echo esc_html($lesson_title); ?></h1>
            <?php if ($lesson_excerpt !== '') : ?>
                <p class="ll-content-lesson-summary"><?php echo esc_html($lesson_excerpt); ?></p>
            <?php endif; ?>
            <?php if (!$is_corpus_text && !$is_cloze && function_exists('ll_tools_render_content_lesson_completion_control')) : ?>
                <div class="ll-content-lesson-progress">
                    <?php
                    echo ll_tools_render_content_lesson_completion_control($lesson_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    ?>
                </div>
            <?php endif; ?>
            <?php if ($print_source_url !== '') : ?>
                <p class="ll-content-lesson-print-source-url">
                    <span><?php echo esc_html__('URL:', 'll-tools-text-domain'); ?></span>
                    <a href="<?php echo esc_url($print_source_url); ?>"><?php echo esc_html($print_source_url); ?></a>
                </p>
            <?php endif; ?>
        </div>
    </header>

    <?php
    if (!$is_cloze && function_exists('ll_tools_render_interlinear_block')) {
        echo ll_tools_render_interlinear_block($lesson_id, $is_corpus_text ? [
            'show_title' => false,
            'labelledby' => $lesson_title_id,
        ] : []); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    ?>

    <?php
    if (!$is_corpus_text && function_exists('ll_tools_render_content_lesson_prerequisites')) {
        echo ll_tools_render_content_lesson_prerequisites($lesson_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    ?>

    <?php if ($is_cloze) : ?>
        <?php echo ll_tools_render_cloze_activity($lesson_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    <?php endif; ?>

    <?php if ($show_media_stage) : ?>
        <section class="ll-content-lesson-stage" data-ll-content-lesson-player>
            <div class="ll-content-lesson-stage__media">
                <?php if ($media_url !== '') : ?>
                    <?php if ($youtube_id === '') : ?>
                        <div class="ll-content-lesson-empty">
                            <?php esc_html_e('No content available.', 'll-tools-text-domain'); ?>
                        </div>
                    <?php elseif ($youtube_id !== null) : ?>
                        <iframe
                            class="ll-content-lesson-media ll-content-lesson-youtube"
                            data-ll-content-lesson-youtube
                            title="<?php echo esc_attr($lesson_title ?: $media_label); ?>"
                            src="<?php echo esc_url('https://www.youtube-nocookie.com/embed/' . $youtube_id . '?playsinline=1'); ?>"
                            loading="lazy"
                            referrerpolicy="strict-origin-when-cross-origin"
                            allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                            allowfullscreen></iframe>
                        <a class="ll-content-lesson-youtube-link"
                            href="<?php echo esc_url('https://www.youtube.com/watch?v=' . $youtube_id); ?>"
                            target="_blank" rel="noopener noreferrer"><?php esc_html_e('Watch on YouTube', 'll-tools-text-domain'); ?></a>
                    <?php elseif ($media_type === 'video') : ?>
                        <?php $poster_url = ll_tools_get_content_lesson_poster_url($lesson_id); ?>
                        <video class="ll-content-lesson-media" data-ll-content-lesson-media controls preload="metadata" playsinline<?php if ($poster_url !== '') : ?> poster="<?php echo esc_url($poster_url); ?>"<?php endif; ?>>
                            <source src="<?php echo esc_url($media_url); ?>" />
                        </video>
                    <?php else : ?>
                        <audio class="ll-content-lesson-media" data-ll-content-lesson-media controls preload="metadata">
                            <source src="<?php echo esc_url($media_url); ?>" />
                        </audio>
                    <?php endif; ?>
                <?php elseif (!$is_corpus_text) : ?>
                    <div class="ll-content-lesson-empty">
                        <?php echo esc_html__('No content available.', 'll-tools-text-domain'); ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($media_type !== 'video' || !empty($cues)) : ?>
            <div class="ll-content-lesson-stage__transcript">
                <div class="ll-content-lesson-stage__heading-row">
                    <h2 class="ll-content-lesson-stage__title"><?php echo esc_html__('Transcript', 'll-tools-text-domain'); ?></h2>
                    <?php if (!empty($cues)) : ?>
                        <span class="ll-content-lesson-stage__count">
                            <?php
                            echo esc_html(sprintf(
                                _n('%d cue', '%d cues', count($cues), 'll-tools-text-domain'),
                                count($cues)
                            ));
                            ?>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if (!empty($cues)) : ?>
                    <div class="ll-content-lesson-transcript" data-ll-content-lesson-transcript aria-label="<?php echo esc_attr__('Transcript', 'll-tools-text-domain'); ?>">
                        <?php foreach ($cues as $cue) : ?>
                            <?php
                            $cue_id = isset($cue['id']) ? (int) $cue['id'] : 0;
                            $cue_start_ms = isset($cue['start_ms']) ? (int) $cue['start_ms'] : 0;
                            $cue_end_ms = isset($cue['end_ms']) ? (int) $cue['end_ms'] : 0;
                            $cue_text = isset($cue['text']) ? (string) $cue['text'] : '';
                            if ($cue_text === '' || $cue_end_ms <= $cue_start_ms) {
                                continue;
                            }
                            ?>
                            <button
                                type="button"
                                class="ll-content-lesson-transcript__cue"
                                data-ll-content-lesson-cue
                                data-cue-id="<?php echo esc_attr((string) $cue_id); ?>"
                                data-start-ms="<?php echo esc_attr((string) $cue_start_ms); ?>"
                                data-end-ms="<?php echo esc_attr((string) $cue_end_ms); ?>"
                                aria-pressed="false">
                                <span class="ll-content-lesson-transcript__time"><?php echo esc_html($format_ms($cue_start_ms)); ?></span>
                                <span class="ll-content-lesson-transcript__text"><?php echo esc_html($cue_text); ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <script type="application/json" data-ll-content-lesson-cues><?php echo $cue_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
                <?php elseif (!$is_corpus_text) : ?>
                    <div class="ll-content-lesson-empty">
                        <?php echo esc_html__('No content available.', 'll-tools-text-domain'); ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php
    if (!$is_cloze && function_exists('ll_tools_render_content_lesson_related_vocab_links')) {
        echo ll_tools_render_lesson_activity_banners($wordset_id, array_column($related_vocab_items, 'id'), $lesson_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo ll_tools_render_content_lesson_related_vocab_links($related_vocab_items, [
            'title' => __('Practice', 'll-tools-text-domain'),
        ]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    ?>

    <?php if (!$is_cloze && trim((string) get_the_content()) !== '') : ?>
        <?php if ($is_article) : ?>
            <article class="ll-content-lesson-article">
                <div class="ll-content-lesson-article__content">
                    <?php the_content(); ?>
                </div>
            </article>
        <?php else : ?>
            <section class="ll-content-lesson-notes">
                <h2 class="ll-content-lessons-section__title"><?php echo esc_html__('Notes', 'll-tools-text-domain'); ?></h2>
                <div class="ll-content-lesson-notes__content">
                    <?php the_content(); ?>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>

    <?php
    if (!$is_corpus_text && function_exists('ll_tools_render_content_lesson_dependents')) {
        echo ll_tools_render_content_lesson_dependents($lesson_id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    ?>
</main>
<?php

get_footer();
