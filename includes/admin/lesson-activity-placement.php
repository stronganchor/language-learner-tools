<?php
/** Placement controls for activities already assigned to a word set. */
defined('ABSPATH') || exit;

function ll_tools_lesson_placement_editor_state(int $id): array {
    if ($id < 1 || !current_user_can('manage_options') || !current_user_can('edit_term', $id)
        || !(get_term($id, 'wordset') instanceof WP_Term)) {
        return [];
    }
    $rows = get_term_meta($id, 'll_tools_lesson_activities', false);
    if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
        return [];
    }
    $items = [];
    foreach (['map-labels', 'family-tree'] as $key) {
        if (ll_tools_lesson_activity_categories($id, $key)) {
            $items[$key] = $rows[0][$key];
        }
    }
    if (!$items) {
        return [];
    }
    // Bind the form to this term and the entire assignment snapshot, including other settings.
    return [
        'items' => $items,
        'original' => $rows[0],
        'action' => 'll_activity_placement_' . $id . '_' . hash('sha256', serialize($rows[0])),
    ];
}

function ll_tools_render_lesson_activity_placement(WP_Term $term): void {
    if ($term->taxonomy !== 'wordset') {
        return;
    }
    $state = ll_tools_lesson_placement_editor_state((int) $term->term_id);
    if (!$state) {
        return;
    }
    ?>
    <tr class="form-field">
        <th scope="row"><?php esc_html_e('Lesson activities', 'll-tools-text-domain'); ?></th>
        <td>
            <?php wp_nonce_field($state['action'], 'll_activity_placement_nonce', false); ?>
            <?php foreach ($state['items'] as $key => $item) :
                $name = 'll_activity_placement[' . $key . ']';
                $card = ($item['placement'] ?? '') === 'level-card';
                $number = $card && is_string($item['quiz_number'] ?? null) ? $item['quiz_number'] : '';
                $title = $key === 'map-labels' ? __('Label the map', 'll-tools-text-domain') : __('Family tree', 'll-tools-text-domain');
                ?>
                <fieldset>
                    <legend><strong><?php echo esc_html($title); ?></strong></legend>
                    <label><input type="radio" name="<?php echo esc_attr($name); ?>[placement]" value="buttons" <?php checked(!$card); ?>>
                        <?php esc_html_e('Show a button on each linked quiz', 'll-tools-text-domain'); ?></label><br>
                    <label><input type="radio" name="<?php echo esc_attr($name); ?>[placement]" value="level-card" <?php checked($card); ?>>
                        <?php esc_html_e('Show one card at the end of each linked level', 'll-tools-text-domain'); ?></label>
                    <p><label><?php esc_html_e('Quiz number (optional)', 'll-tools-text-domain'); ?>
                        <input type="text" dir="ltr" name="<?php echo esc_attr($name); ?>[quiz_number]"
                            value="<?php echo esc_attr($number); ?>" maxlength="24" pattern="[0-9]+([.][0-9]+)*"
                            aria-describedby="ll-activity-number-help" style="width: 10em"></label></p>
                </fieldset>
            <?php endforeach; ?>
            <p class="description" id="ll-activity-number-help"><?php esc_html_e('For level cards only. Use digits separated by dots or leave blank to show just the activity name.', 'll-tools-text-domain'); ?></p>
        </td>
    </tr>
    <?php
}
add_action('wordset_edit_form_fields', 'll_tools_render_lesson_activity_placement');

/** Reject partial forms and concurrent changes. A placement edit must never create or reassign a game. */
function ll_tools_save_lesson_activity_placement(int $id, array $request): bool {
    $state = ll_tools_lesson_placement_editor_state($id);
    $nonce = $request['ll_activity_placement_nonce'] ?? null;
    $items = $request['ll_activity_placement'] ?? null;
    if (!$state || !is_string($nonce) || !wp_verify_nonce($nonce, $state['action'])
        || !is_array($items) || count($items) !== count($state['items'])) {
        return false;
    }
    $next = $state['original'];
    foreach (array_keys($state['items']) as $key) {
        $fields = $items[$key] ?? null;
        if (!is_array($fields) || count($fields) !== 2 || !is_string($fields['quiz_number'] ?? null)
            || !in_array($fields['placement'] ?? null, ['buttons', 'level-card'], true)) {
            return false;
        }
        unset($next[$key]['placement'], $next[$key]['quiz_number']);
        if ($fields['placement'] === 'level-card') {
            $next[$key]['placement'] = 'level-card';
            $number = $fields['quiz_number'];
            if ($number !== '') {
                if (strlen($number) > 24 || !preg_match('/^[0-9]+(?:\.[0-9]+)*$/D', $number)) {
                    return false;
                }
                $next[$key]['quiz_number'] = $number;
            }
        }
    }
    if ($next === $state['original']) {
        return true;
    }
    // The previous-value condition also protects edits racing the nonce check.
    return update_term_meta($id, 'll_tools_lesson_activities', wp_slash($next), $state['original']) === true;
}

function ll_tools_handle_lesson_activity_placement(int $id): void {
    if (($_POST['action'] ?? '') !== 'editedtag' || ($_POST['taxonomy'] ?? '') !== 'wordset'
        || ($_POST['tag_ID'] ?? '') !== (string) $id
        || (!isset($_POST['ll_activity_placement_nonce']) && !isset($_POST['ll_activity_placement']))) {
        return;
    }
    $fields = array_intersect_key($_POST, ['ll_activity_placement_nonce' => true, 'll_activity_placement' => true]);
    if (!ll_tools_wordset_verify_core_term_form_nonce($_POST)
        || !ll_tools_save_lesson_activity_placement($id, wp_unslash($fields))) {
        add_filter('redirect_term_location', 'll_tools_lesson_placement_error_redirect');
    }
}
add_action('edited_wordset', 'll_tools_handle_lesson_activity_placement');

function ll_tools_lesson_placement_error_redirect(string $location): string {
    return add_query_arg('ll_activity_error', '1', remove_query_arg('message', $location));
}

function ll_tools_lesson_placement_notice(): void {
    if (($_GET['ll_activity_error'] ?? '') === '1' && current_user_can('manage_options')
        && (get_current_screen()->taxonomy ?? '') === 'wordset') {
        echo '<div class="notice notice-error"><p>' . esc_html__('Lesson activity settings were not saved. Reopen the word set and check the placement and quiz number.', 'll-tools-text-domain') . '</p></div>';
    }
}
add_action('admin_notices', 'll_tools_lesson_placement_notice');
add_filter('removable_query_args', static function (array $args): array {
    $args[] = 'll_activity_error';
    return $args;
});
