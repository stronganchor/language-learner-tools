<?php
if (!defined('WPINC')) { die; }

// Vars: $embed (bool), $category_label_text (string), $quiz_font (string), $mode_ui (array)
$tmpl_ll_config = isset($ll_config) && is_array($ll_config) ? $ll_config : [];
// Reuse the controller's permission-filtered catalog. Dashboard and quiz-grid
// launchers also create widgets, but their hidden shells are never destinations.
$standalone_quiz = !$embed && empty($tmpl_ll_config['launchContext']) && !empty($tmpl_ll_config['categories'])
    && ($tmpl_ll_config['availableModes'] ?? null) !== [] && is_singular(['post', 'page'])
    && (int) get_the_ID() === (int) get_queried_object_id()
    && get_post_status() === 'publish' && get_post_field('post_password', get_the_ID(), 'raw') === ''
    && has_shortcode((string) get_post_field('post_content', get_the_ID(), 'raw'), 'flashcard_widget');
if ($standalone_quiz && function_exists('ll_tools_simple_quiz_requested') && ll_tools_simple_quiz_requested()) {
    $widget_categories = $tmpl_ll_config['categories'];
    $widget_wordsets = $tmpl_ll_config['wordsetIds'] ?? [];
    $category_id = count($widget_categories) === 1 && !empty($tmpl_ll_config['categoriesPreselected'])
        ? (int) ($widget_categories[0]['id'] ?? 0) : 0;
    $widget_link = ll_tools_simple_quiz_link(
        $category_id,
        count($widget_wordsets) === 1 ? (int) $widget_wordsets[0] : 0,
        (int) ($tmpl_ll_config['lessonId'] ?? 0)
    );
    if ($widget_link !== '') {
        echo $widget_link;
        return;
    }
}
$mode_ui = (isset($mode_ui) && is_array($mode_ui)) ? $mode_ui : [];
?>
<?php if (!empty($quiz_font)): ?>
<style>
  #ll-tools-flashcard .text-based { font-family: "<?php echo esc_attr($quiz_font); ?>", sans-serif; }
</style>
<?php endif; ?>

<?php
$tmpl_wordset = isset($wordset) ? (string) $wordset : '';
$tmpl_wordset_fallback = !empty($wordset_fallback);
$pre_reader = !empty($tmpl_ll_config['preReader']);
$tmpl_ll_config_json = wp_json_encode($tmpl_ll_config);
$tmpl_gender_options = isset($tmpl_ll_config['genderOptions']) && is_array($tmpl_ll_config['genderOptions'])
  ? array_values(array_filter(array_map('strval', $tmpl_ll_config['genderOptions']), function ($opt) { return $opt !== ''; }))
  : [];
$tmpl_gender_mode_visible = !empty($tmpl_ll_config['genderEnabled']) && count($tmpl_gender_options) >= 2;
?>
<div id="ll-tools-flashcard-container"
     class="ll-tools-flashcard-container"
     <?php if ($standalone_quiz): ?>data-ll-standalone-quiz="1"<?php endif; ?>
     data-wordset="<?php echo esc_attr($tmpl_wordset); ?>"
     data-wordset-fallback="<?php echo $tmpl_wordset_fallback ? '1' : '0'; ?>"
     data-ll-config="<?php echo esc_attr($tmpl_ll_config_json); ?>">
  <?php if (!$embed): ?>
    <button id="ll-tools-start-flashcard" type="button"<?php if ($pre_reader) : ?> aria-label="<?php esc_attr_e('Start', 'll-tools-text-domain'); ?>"<?php endif; ?>>
      <?php if ($pre_reader) : ?><span aria-hidden="true">▶</span><?php else : esc_html_e('Start', 'll-tools-text-domain'); endif; ?>
    </button>
  <?php endif; ?>

  <?php
  ll_tools_render_flashcard_overlay_shell([
    'include_category_selection' => true,
    'include_loading_status' => true,
    'show_category_display' => !$embed && !$pre_reader,
    'pre_reader' => $pre_reader,
    'allow_advanced_quizzes' => $tmpl_ll_config['allowAdvancedQuizzes'] ?? true,
    'category_label_text' => isset($category_label_text) ? (string) $category_label_text : '',
    'mode_ui' => $mode_ui,
    'gender_mode_visible' => $tmpl_gender_mode_visible,
    'listening_results_fallback' => __('Replay Listening', 'll-tools-text-domain'),
  ]);
  ll_tools_render_flashcard_repeat_button_init_script();
  ?>
</div>
