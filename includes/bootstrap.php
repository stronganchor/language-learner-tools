<?php // /includes/bootstrap.php
if (!defined('WPINC')) { die; }

// Include asset management
require_once(__DIR__ . '/assets.php');
require_once __DIR__ . '/lib/php-compat.php';
require_once __DIR__ . '/lib/learner-registration-settings.php';
require_once __DIR__ . '/lib/mutation-job-state.php';
require_once __DIR__ . '/lib/schema-maintenance.php';
require_once __DIR__ . '/lib/static-cache-maintenance.php';
require_once __DIR__ . '/lib/expired-transient-maintenance.php';
require_once __DIR__ . '/lib/public-ajax-resource-guards.php';
require_once __DIR__ . '/lib/wordset-category-search-index.php';
require_once __DIR__ . '/lib/wordset-category-search-incremental.php';
require_once __DIR__ . '/lib/wordset-category-search-worker.php';
require_once __DIR__ . '/lib/public-aggregate-worker.php';
require_once __DIR__ . '/lib/sort.php';
require_once __DIR__ . '/lib/text-display.php';
require_once __DIR__ . '/lib/zazaki-alphabet.php';
require_once __DIR__ . '/lib/entity-translations.php';
require_once __DIR__ . '/lib/wordset-language-settings.php';
require_once __DIR__ . '/lib/ipa-keyboard-inventory.php';
require_once __DIR__ . '/lib/webp-optimizer-summary.php';
require_once __DIR__ . '/lib/word-translations.php';
require_once __DIR__ . '/lib/audio-originals.php';
require_once __DIR__ . '/lib/audio-file-analysis.php';
require_once __DIR__ . '/lib/custom-stt-endpoint.php';
require_once __DIR__ . '/lib/internal-review-notes.php';
require_once __DIR__ . '/lib/interlinear.php';
require_once __DIR__ . '/lib/site-sync.php';

// Include template loader
require_once __DIR__ . '/template-loader.php';
require_once __DIR__ . '/teacher-classes.php';
require_once __DIR__ . '/login-window.php';
require_once __DIR__ . '/lib/family-profile-avatars.php';
require_once __DIR__ . '/family-profiles.php';
require_once __DIR__ . '/lib/family-registration.php';
require_once __DIR__ . '/lib/family-registration-ui.php';
require_once __DIR__ . '/lib/child-profile-content.php';
require_once __DIR__ . '/family-profile-switch.php';
require_once __DIR__ . '/family-profiles-ui.php';
require_once __DIR__ . '/lib/family-points.php';
require_once __DIR__ . '/family-points-ui.php';
require_once __DIR__ . '/lib/media-proxy.php';
require_once __DIR__ . '/lib/image-aspect.php';
require_once __DIR__ . '/lib/image-animation.php';
require_once __DIR__ . '/lib/word-option-rules.php';
require_once __DIR__ . '/lib/image-hash.php';
require_once __DIR__ . '/lib/image-match-index.php';
require_once __DIR__ . '/flashcard-shell.php';

// Include custom post types
require_once(__DIR__ . '/post-types/words-post-type.php');
require_once(__DIR__ . '/post-types/dictionary-entry-post-type.php');
require_once(__DIR__ . '/post-types/word-image-post-type.php');
require_once(__DIR__ . '/post-types/word-audio-post-type.php');
require_once(__DIR__ . '/post-types/prompt-card-post-type.php');
require_once(__DIR__ . '/post-types/vocab-lesson-post-type.php');
require_once(__DIR__ . '/post-types/content-lesson-post-type.php');
require_once(__DIR__ . '/lib/dictionary-sources.php');
require_once(__DIR__ . '/lib/dictionary-static-cache.php');
require_once(__DIR__ . '/lib/public-static-cache.php');
require_once(__DIR__ . '/lib/dictionary-search-index.php');
require_once(__DIR__ . '/lib/dictionary-browser.php');
require_once(__DIR__ . '/lib/dictionary-snapshot.php');

// Include taxonomies
require_once(__DIR__ . '/taxonomies/word-category-taxonomy.php');
require_once(__DIR__ . '/taxonomies/wordset-taxonomy.php');
require_once(__DIR__ . '/lib/wordset-curriculum.php');
require_once(__DIR__ . '/lib/wordset-level-labels.php');
require_once(__DIR__ . '/lib/wordset-level-completion.php');
require_once(__DIR__ . '/lib/wordset-level-page.php');
require_once(__DIR__ . '/lib/wordset-level-progress.php');
require_once(__DIR__ . '/lib/wordset-level-quiz.php');
require_once(__DIR__ . '/taxonomies/language-taxonomy.php');
require_once(__DIR__ . '/taxonomies/part-of-speech-taxonomy.php');
require_once(__DIR__ . '/taxonomies/recording-type-taxonomy.php');
require_once(__DIR__ . '/wordset-isolation.php');
require_once(__DIR__ . '/wordset-templates.php');
require_once __DIR__ . '/lib/flashcard-payload-materializer.php';
require_once __DIR__ . '/lib/quiz-sampling.php';

// Include user roles
require_once(__DIR__ . '/user-roles/wordset-manager.php');
require_once(__DIR__ . '/user-roles/ll-tools-editor.php');
require_once(__DIR__ . '/user-roles/learner-role.php');
require_once(__DIR__ . '/user-roles/audio-recorder-role.php');
require_once(__DIR__ . '/user-roles/teacher-role.php');

// Include shortcode-providing/admin-shared modules.
// These live under /admin for historical reasons but can be used on public pages.
require_once(__DIR__ . '/admin/uploads/upload-scope.php');
require_once(__DIR__ . '/admin/uploads/audio-upload-form.php');
require_once(__DIR__ . '/admin/uploads/image-upload-form.php');
require_once(__DIR__ . '/lib/context-review.php');
require_once(__DIR__ . '/lib/review-day-cache.php');
require_once __DIR__ . '/lib/self-check-reference.php';
require_once(__DIR__ . '/user-progress.php');
require_once(__DIR__ . '/content-lesson-progress.php');
require_once(__DIR__ . '/user-study.php');
require_once(__DIR__ . '/user-progress-report-data.php');
require_once(__DIR__ . '/lms/credential-store.php');
require_once(__DIR__ . '/lms/assignments.php');
require_once(__DIR__ . '/lms/grade-delivery.php');
require_once(__DIR__ . '/vendor/php-jwt/autoload.php');
require_once(__DIR__ . '/lms/assignment-experience.php');
require_once(__DIR__ . '/lms/lti.php');
require_once(__DIR__ . '/lms/lti-accounts.php');
require_once(__DIR__ . '/lms/google-classroom.php');
require_once(__DIR__ . '/offline-app-sync.php');
require_once(__DIR__ . '/guest-activity.php');
require_once(__DIR__ . '/privacy.php');
require_once(__DIR__ . '/admin/privacy-cleanup-health.php');
// Its bounded continuation must also be registered during WP-Cron requests.
require_once(__DIR__ . '/admin/example-sentence-migration.php');

// Include API integrations (used by recorder flows on public pages)
require_once(__DIR__ . '/admin/api/deepl-api.php');
require_once(__DIR__ . '/admin/api/assemblyai-api.php');
require_once(__DIR__ . '/api/automation-rest.php');
require_once(__DIR__ . '/api/lms-rest.php');
// Word option rules now power a lesson-side modal as well as the admin screen.
require_once(__DIR__ . '/admin/word-option-rules-admin.php');
// The wordset also offers a single-recording view of the Audio Processor.
require_once(__DIR__ . '/admin/audio-processor-admin.php');

// Load admin-only tools and screens only for admin/WP-CLI requests.
if (!function_exists('ll_tools_should_load_admin_modules')) {
    function ll_tools_should_load_admin_modules() {
        // PHPUnit integration tests call many admin/import helper functions directly
        // in a front-end bootstrap context, so keep those modules available there.
        if (defined('WP_TESTS_DOMAIN')) {
            return true;
        }

        if (is_admin()) {
            return true;
        }

        return defined('WP_CLI') && WP_CLI;
    }
}

if (ll_tools_should_load_admin_modules()) {
    require_once(__DIR__ . '/admin/admin-dashboard-menu.php');
    require_once(__DIR__ . '/admin/missing-audio-admin-page.php');
    require_once(__DIR__ . '/admin/audio-image-matcher.php');
    require_once(__DIR__ . '/admin/settings.php');
    require_once(__DIR__ . '/admin/zipa-settings.php');
    require_once(__DIR__ . '/admin/login-blocks-admin.php');
    require_once(__DIR__ . '/admin/recording-types-admin.php');
    require_once(__DIR__ . '/admin/metabox-word-audio-parent.php');
    require_once(__DIR__ . '/admin/bulk-translation-admin.php');
    require_once(__DIR__ . '/admin/bulk-word-import-admin.php');
    require_once(__DIR__ . '/admin/prompt-audio-import-admin.php');
    require_once(__DIR__ . '/admin/dictionary-import-admin.php');
    require_once(__DIR__ . '/admin/dictionary-sources-admin.php');
    require_once(__DIR__ . '/admin/export-import.php');
    require_once(__DIR__ . '/admin/offline-app-export.php');
    require_once(__DIR__ . '/admin/category-video-export.php');
    require_once(__DIR__ . '/admin/user-progress-report.php');
    require_once(__DIR__ . '/admin/teacher-classes-page.php');
    require_once(__DIR__ . '/admin/google-classroom-integration.php');
    require_once(__DIR__ . '/admin/lti-integration.php');
    require_once(__DIR__ . '/admin/word-images-fixer.php');
    require_once(__DIR__ . '/admin/ipa-keyboard-admin.php');
    require_once(__DIR__ . '/admin/image-aspect-normalizer-admin.php');
    require_once(__DIR__ . '/admin/image-webp-optimizer-admin.php');
    require_once(__DIR__ . '/admin/orphan-media-admin.php');
    require_once(__DIR__ . '/admin/split-word-admin.php');
    require_once(__DIR__ . '/admin/duplicate-category-words-admin.php');
    require_once(__DIR__ . '/admin/site-sync-admin.php');
    require_once(__DIR__ . '/migrations/legacy-content-lessons.php');
}

if (defined('WP_CLI') && WP_CLI) {
    require_once __DIR__ . '/cli/cli-support.php';
    require_once __DIR__ . '/cli/class-ll-tools-cli-command.php';

    if (class_exists('WP_CLI') && class_exists('LL_Tools_CLI_Command')) {
        WP_CLI::add_command('ll-tools', 'LL_Tools_CLI_Command');

        $ll_tools_cli_aliases = [
            'll-tools wordset-search-worker' => 'wordset_search_worker',
            'll-tools public-aggregate-worker' => 'public_aggregate_worker',
            'll-tools wordset-create' => 'wordset_create',
            'll-tools wordset-isolation-migrate' => 'wordset_isolation_migrate',
            'll-tools wordset-missing-meta' => 'wordset_missing_meta',
            'll-tools word-bulk-update' => 'word_bulk_update',
            'll-tools legacy-lessons-migrate' => 'legacy_lessons_migrate',
            'll-tools wordset-report' => 'wordset_report',
        ];
        $ll_tools_cli_command = new LL_Tools_CLI_Command();

        foreach ($ll_tools_cli_aliases as $command_name => $method_name) {
            if (is_callable([$ll_tools_cli_command, $method_name])) {
                WP_CLI::add_command($command_name, [$ll_tools_cli_command, $method_name]);
            }
        }
    }
}

// Include pages
require_once(__DIR__ . '/pages/quiz-pages.php');
if (function_exists('ll_tools_register_autopage_activation') && defined('LL_TOOLS_MAIN_FILE')) {
    ll_tools_register_autopage_activation(LL_TOOLS_MAIN_FILE);
}
require_once(__DIR__ . '/pages/vocab-lesson-pages.php');
require_once(__DIR__ . '/pages/content-lesson-pages.php');
require_once(__DIR__ . '/pages/wordset-games.php');
require_once(__DIR__ . '/pages/game-learning.php');
require_once(__DIR__ . '/pages/listening-games.php');
require_once(__DIR__ . '/lib/zipa-settings.php');
require_once(__DIR__ . '/lib/zipa-matcher.php');
require_once(__DIR__ . '/pages/wordset-zipa-games.php');
require_once(__DIR__ . '/pages/wordset-busy-pictures.php');
require_once(__DIR__ . '/pages/picture-parts.php');
require_once(__DIR__ . '/pages/wordset-gender-game.php');
require_once(__DIR__ . '/pages/wordset-game-demos.php');
require_once(__DIR__ . '/lib/lesson-activities.php');
if (is_admin()) {
    require_once __DIR__ . '/admin/lesson-activity-placement.php';
}
require_once(__DIR__ . '/pages/wordset-pages.php');
require_once(__DIR__ . '/pages/wordset-editor.php');
require_once(__DIR__ . '/pages/wordset-transcription-review.php');
require_once(__DIR__ . '/lib/wordset-level-daily-transcription.php');
require_once(__DIR__ . '/pages/default-shortcode-page-helper.php');
require_once(__DIR__ . '/pages/recording-page.php');
require_once(__DIR__ . '/pages/editor-hub-page.php');
require_once(__DIR__ . '/pages/dictionary-page.php');
require_once(__DIR__ . '/pages/site-tools-page.php');
require_once(__DIR__ . '/lib/ai-crawler-support.php');
// Note: embed-page.php is loaded via template_include filter, not require

// Include shortcodes
require_once(__DIR__ . '/shortcodes/flashcard-widget.php');
require_once(__DIR__ . '/shortcodes/word-audio-shortcode.php');
require_once(__DIR__ . '/shortcodes/interlinear-shortcode.php');
require_once(__DIR__ . '/shortcodes/semantic-mark-shortcode.php');
require_once(__DIR__ . '/shortcodes/content-lesson-index-shortcode.php');
require_once(__DIR__ . '/shortcodes/word-grid-shortcode.php');
require_once(__DIR__ . '/shortcodes/ranked-word-list-shortcode.php');
require_once(__DIR__ . '/shortcodes/editor-hub-shortcode.php');
require_once(__DIR__ . '/shortcodes/image-copyright-grid-shortcode.php');
require_once(__DIR__ . '/shortcodes/audio-credit-grid-shortcode.php');
require_once(__DIR__ . '/shortcodes/quiz-pages-shortcodes.php');
require_once(__DIR__ . '/shortcodes/audio-recording-shortcode.php');
require_once(__DIR__ . '/lib/recording-history.php');
require_once(__DIR__ . '/lib/voice-review.php');
require_once(__DIR__ . '/lib/voice-review-replace.php');
require_once(__DIR__ . '/admin/voice-review-archive.php');
require_once(__DIR__ . '/pages/voice-review.php');
require_once(__DIR__ . '/shortcodes/language-switcher-shortcode.php');
require_once(__DIR__ . '/shortcodes/wordset-page-shortcode.php');
require_once(__DIR__ . '/shortcodes/wordset-buttons-shortcode.php');
require_once(__DIR__ . '/shortcodes/dictionary-shortcode.php');
require_once(__DIR__ . '/shortcodes/source-glossary.php');
require_once(__DIR__ . '/shortcodes/site-tools-shortcode.php');

// Include the plugin update checker only on admin/cron/CLI requests.
if (!function_exists('ll_tools_should_boot_update_checker') || ll_tools_should_boot_update_checker()) {
    require_once LL_TOOLS_BASE_PATH . 'vendor/plugin-update-checker/plugin-update-checker.php';
}

// Include other utility files
require_once(__DIR__ . '/i18n/language-switcher.php');
