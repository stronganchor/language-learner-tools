<?php
if (!defined('ABSPATH')) { exit; }

function ll_tools_family_render_signup_picture(array $picture): void {
    ?>
    <span class="ll-signup-child-picture" data-ll-register-child-photo aria-hidden="true">
        <?php if (!empty($picture['url'])) : ?>
            <img src="<?php echo esc_url($picture['url']); ?>"
                 style="<?php echo esc_attr(ll_tools_family_avatar_crop_style($picture)); ?>"
                 width="44" height="44" loading="lazy" decoding="async" alt="" />
        <?php elseif (!empty($picture['symbol'])) : ?>
            <?php echo esc_html($picture['symbol']); ?>
        <?php else : ?>
            <?php ll_tools_family_render_avatar_silhouette(); ?>
        <?php endif; ?>
    </span>
    <?php
}

function ll_tools_family_render_signup_child_row(int $index, array $values, array $pictures): void {
    $prefix = 'll_tools_register_children[' . $index . ']';
    $first_name = (string) ($values['first_name'] ?? '');
    $initial = ll_tools_family_profile_initial($first_name);
    $selected = (string) ($values['avatar'] ?? '');
    if (!isset($pictures[$selected])) {
        $selected = '';
    }
    ?>
    <fieldset class="ll-signup-child" data-ll-register-child-row="<?php echo esc_attr((string) $index); ?>">
        <legend class="screen-reader-text"><?php esc_html_e('Child profile', 'll-tools-text-domain'); ?></legend>
        <div class="ll-signup-child-fields">
            <label>
                <span><?php esc_html_e('First name', 'll-tools-text-domain'); ?></span>
                <input type="text" name="<?php echo esc_attr($prefix . '[first_name]'); ?>" data-ll-register-child-field="first_name"
                       value="<?php echo esc_attr($first_name); ?>"
                       maxlength="160" autocomplete="off" required />
            </label>
            <label>
                <span><?php esc_html_e('Birth year', 'll-tools-text-domain'); ?> <small><?php esc_html_e('Optional', 'll-tools-text-domain'); ?></small></span>
                <input type="number" name="<?php echo esc_attr($prefix . '[birth_year]'); ?>" data-ll-register-child-field="birth_year"
                       value="<?php echo esc_attr((string) ($values['birth_year'] ?? '')); ?>" inputmode="numeric"
                       min="<?php echo esc_attr((string) LL_TOOLS_FAMILY_REGISTRATION_MIN_BIRTH_YEAR); ?>"
                       max="<?php echo esc_attr((string) ll_tools_family_registration_current_year()); ?>"
                       step="1" autocomplete="off" />
            </label>
        </div>
        <details class="ll-signup-child-picker" data-ll-register-child-picker>
            <summary>
                <span class="ll-signup-child-preview" data-ll-register-child-preview aria-hidden="true">
                    <span data-ll-register-child-preview-picture><?php ll_tools_family_render_signup_picture($pictures[$selected]); ?></span>
                    <span class="ll-signup-child-initial" data-ll-register-child-initial<?php if ($initial === '') echo ' hidden'; ?>><?php echo esc_html($initial); ?></span>
                </span>
                <span><?php esc_html_e('Change picture', 'll-tools-text-domain'); ?></span>
            </summary>
            <div class="ll-signup-child-choices" role="group" aria-label="<?php esc_attr_e('Change picture', 'll-tools-text-domain'); ?>">
                <?php foreach ($pictures as $picture) : ?>
                    <label class="ll-signup-child-choice<?php if ($picture['value'] === '') echo ' ll-signup-child-choice--auto'; ?>"
                           title="<?php echo esc_attr($picture['label']); ?>">
                        <input type="radio" name="<?php echo esc_attr($prefix . '[avatar]'); ?>" data-ll-register-child-field="avatar"
                               value="<?php echo esc_attr($picture['value']); ?>" aria-label="<?php echo esc_attr($picture['label']); ?>"
                               <?php checked($picture['value'] === $selected); ?> />
                        <?php ll_tools_family_render_signup_picture($picture); ?>
                        <?php if ($picture['value'] === '') : ?><span><?php echo esc_html($picture['label']); ?></span><?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </details>
        <button type="button" class="ll-signup-child-remove" data-ll-register-child-remove
                aria-label="<?php esc_attr_e('Remove child profile', 'll-tools-text-domain'); ?>">
            <?php esc_html_e('Remove', 'll-tools-text-domain'); ?>
        </button>
    </fieldset>
    <?php
}

/** Optional family step in public learner registration. No learner data is used to build the picture catalogue. */
function ll_tools_family_render_registration_children(array $rows = []): void {
    $rows = array_slice(array_values($rows), 0, LL_TOOLS_FAMILY_MAX_CHILD_PROFILES);
    $pictures = array_column(ll_tools_family_avatar_pool(), null, 'value');
    $pictures = ['' => ['value' => '', 'label' => __('Automatic', 'll-tools-text-domain')]] + $pictures;
    $add_first = __('Add child profile', 'll-tools-text-domain');
    $add_another = __('Add another child profile', 'll-tools-text-domain');
    ?>
    <div class="ll-signup-children" data-ll-register-children="<?php echo esc_attr((string) LL_TOOLS_FAMILY_MAX_CHILD_PROFILES); ?>" <?php if (!$rows) echo 'hidden'; ?>>
        <div class="ll-signup-child-rows" data-ll-register-child-rows>
            <?php foreach ($rows as $index => $row) ll_tools_family_render_signup_child_row($index, $row, $pictures); ?>
        </div>
        <button type="button" class="ll-signup-child-add" data-ll-register-child-add
                data-first-label="<?php echo esc_attr($add_first); ?>" data-another-label="<?php echo esc_attr($add_another); ?>" hidden>
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
            <span data-ll-register-child-add-label><?php echo esc_html($rows ? $add_another : $add_first); ?></span>
        </button>
        <template data-ll-register-child-template>
            <?php ll_tools_family_render_signup_child_row(0, [], $pictures); ?>
        </template>
    </div>
    <?php
}
