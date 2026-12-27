<?php
/**
 * Builds local, bounded workflow context packs for LL Tools analysis.
 *
 * Examples:
 *   php scripts/build-ai-context-pack.php --list
 *   php scripts/build-ai-context-pack.php --pack wordset-vocab-manager
 *   php scripts/build-ai-context-pack.php --pack performance-benchmark --output -
 *   php scripts/build-ai-context-pack.php --all --format both
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must be run from the command line.\n");
    exit(1);
}

$root = dirname(__DIR__);
$options = getopt('', [
    'help',
    'list',
    'suggest-pack:',
    'activity-report',
    'pack:',
    'all',
    'output:',
    'format:',
    'json',
    'max-chars:',
    'max-file-chars:',
    'excerpt-lines:',
    'history-months:',
    'max-change-files:',
    'manifest-only',
    'changed-only',
    'include-untracked',
    'check',
]);

$packs = ll_tools_context_pack_definitions();
$aliases = [
    'wordset-page' => 'wordset-vocab-manager',
    'wordset-editor' => 'wordset-vocab-manager',
    'word-grid' => 'wordset-vocab-manager',
    'ranked-word-list' => 'wordset-vocab-manager',
    'transcription-manager' => 'recording-media-transcription',
    'dictionary' => 'dictionary-i18n-cache',
    'imports-sync' => 'automation-import-sync',
];

if (isset($options['help'])) {
    ll_tools_context_pack_print_usage();
    exit(0);
}

if (isset($options['list'])) {
    foreach ($packs as $name => $pack) {
        echo $name . ' - ' . $pack['description'] . PHP_EOL;
    }
    if ($aliases) {
        echo PHP_EOL . 'Aliases:' . PHP_EOL;
        foreach ($aliases as $alias => $target) {
            echo $alias . ' -> ' . $target . PHP_EOL;
        }
    }
    exit(0);
}

$format = isset($options['json']) ? 'json' : strtolower((string) ($options['format'] ?? 'markdown'));
if (!in_array($format, ['markdown', 'json', 'both'], true)) {
    fwrite(STDERR, "--format must be markdown, json, or both.\n");
    exit(1);
}

$settings = [
    'max_chars' => max(0, (int) ($options['max-chars'] ?? 120000)),
    'max_file_chars' => max(500, (int) ($options['max-file-chars'] ?? 12000)),
    'excerpt_lines' => max(20, (int) ($options['excerpt-lines'] ?? 80)),
    'history_months' => max(0, (int) ($options['history-months'] ?? 12)),
    'max_change_files' => max(0, (int) ($options['max-change-files'] ?? 12)),
    'manifest_only' => isset($options['manifest-only']),
    'changed_only' => isset($options['changed-only']),
    'include_untracked' => isset($options['include-untracked']),
    'check' => isset($options['check']),
];

$output = (string) ($options['output'] ?? '');

if (isset($options['suggest-pack'])) {
    $suggestions = ll_tools_context_pack_suggest_packs($packs, $aliases, (string) $options['suggest-pack'], $settings);
    ll_tools_context_pack_emit_auxiliary_result($root, $output, 'pack-suggestions', $format, $suggestions);
    exit(0);
}

if (isset($options['activity-report'])) {
    $activityReport = ll_tools_context_pack_activity_report($root, $packs, $settings);
    ll_tools_context_pack_emit_auxiliary_result($root, $output, 'file-activity-report', $format, $activityReport);
    exit(0);
}

$packNames = [];
if (isset($options['all'])) {
    $packNames = array_keys($packs);
} else {
    $packName = (string) ($options['pack'] ?? '');
    $packName = $aliases[$packName] ?? $packName;
    if ($packName === '' || !isset($packs[$packName])) {
        fwrite(STDERR, "Missing or unknown --pack value.\n\n");
        ll_tools_context_pack_print_usage();
        exit(1);
    }
    $packNames = [$packName];
}

if (count($packNames) > 1 && $output === '-') {
    fwrite(STDERR, "--output - is only supported for a single pack.\n");
    exit(1);
}

$exitCode = 0;
foreach ($packNames as $packName) {
    $packResult = ll_tools_context_pack_build($root, $packName, $packs[$packName], $settings);
    if ($settings['check'] && $packResult['missing']) {
        $exitCode = 1;
    }

    if ($output === '-') {
        echo ll_tools_context_pack_render_for_format($packResult, $format, true);
        continue;
    }

    $target = ll_tools_context_pack_output_target($root, $output, $packName, $format);
    ll_tools_context_pack_write_result($packResult, $target, $format);
}

exit($exitCode);

function ll_tools_context_pack_definitions(): array
{
    return [
        'core-runtime-data-model' => [
            'description' => 'Bootstrap, assets, templates, post types, taxonomies, roles, and wordset isolation.',
            'load_when' => 'A change touches plugin loading, core taxonomies, CPT registration, roles, templates, or source/docs contracts.',
            'signals' => [
                'bootstrap',
                'plugin activation',
                'asset enqueue',
                'semantic mark shortcode',
                'legacy color shortcode',
                'll_mark',
                'color1',
                'template override',
                'custom post type',
                'taxonomy',
                'roles capabilities',
                'wordset isolation',
                'wordset isolation migration',
                'LL_TOOLS_WORDSET_ISOLATION_CURRENT_MIGRATION_VERSION',
                'wordset-isolation-migrate',
                'allow-large-option-rules',
                'prompt card progress',
                'stale recommendation activity',
                'recommendation queue',
                'last recommendation',
                'recommendation deferrals',
                'source docs contract',
                'direct include order',
                'public login',
                'family profile',
                'child profile',
                'parent pin',
                'username suggestion',
                'authentication byte bound',
                'atomic rate limit',
            ],
            'invariants' => [
                'Bootstrap include order must match CODEBASE_ARCHITECTURE.md.',
                'Admin quiz-count preparation is globally loaded for cron from words-post-type.php; ordinary notices never execute global category or draft scans.',
                'Template overrides must respect includes/template-loader.php order.',
                'Asset enqueues should use ll_enqueue_asset_by_timestamp().',
                'Public semantic marks use one allowlisted class-only renderer; legacy color aliases preserve their exact documented tones without reflecting attributes into markup.',
                'Wordset ownership and isolation rules must stay consistent across CPTs and taxonomies.',
                'The isolation coordinator observes child advisory ownership with ll_tools_mutation_job_is_locked, using the same canonical name as acquisition. Inactive child state or an expired transient does not imply an idle worker; failed ownership reads retain retry intent and child state.',
                'The wordset-isolation migration is a bounded, resumable, lease-fenced state machine; exact checkpoints must persist before the target version is published.',
                'Each isolation-migration batch defers eager generated-page maintenance while preserving any outer queue; only a durable completed checkpoint may persist a new locked coordinator generation that tags complete fresh quiz/vocab passes, repairs child transport, and supervises exact completion.',
                'Category isolation is mode-specific: explicit category writes preserve valid owned assignments, wordset events expand sources only into actually added scopes, migration keeps full source-by-wordset expansion, and legacy or out-of-scope rows remap across the active set.',
                'Before user-meta repair, preflight every required category mapping; global goal lists preserve the bounded already-materialized family expansion without crossing preferred wordsets, deleted-category progress is allowed only when the production repair is exactly identity-preserving, and exact-prev-value CAS failures must not advance the cursor.',
                'Recommendation queues and last activities may drop a whole regenerable activity only when the shared classifier proves that a referenced category term is absent; lookup errors and all-live mapping failures remain fail-closed, and durable stores never inherit this exception. Queue inspection is capped at sixteen, oversized runtime views regenerate from empty without mutating evidence, self-repair uses cache-aware exact-value CAS, and migration re-preflights the exact baseline plus rejects repair-time errors.',
                'Recommendation deferrals retain bounded session word IDs for exact signature re-keying; only legacy rows whose categories change without enough information for an exact re-key may be dropped.',
                'Learner-registration option updates use one always-loaded synchronizer; multisite transitions may toggle only user registration while preserving the existing site-registration state.',
                'Public authentication and registration admission uses shared atomic fixed-window counters; a successful login refunds only its own reservation, raw credentials are byte-bounded before hashing, and username collision search remains one bounded query.',
                'A switched child may return only from its exact learner session to the parent session that initiated the switch. The session must still be valid and the relationship must still exist.',
            ],
            'sources' => [
                'language-learner-tools.php',
                'includes/bootstrap.php',
                'includes/assets.php',
                'includes/lib/learner-registration-settings.php',
                'includes/shortcodes/semantic-mark-shortcode.php',
                'includes/template-loader.php',
                'includes/post-types/*.php',
                'includes/lib/admin-quiz-counts.php',
                'includes/lib/webp-optimizer-summary.php',
                'includes/lib/complete-source-reads.php',
                'includes/lib/ipa-keyboard-analysis.php',
                'includes/lib/ipa-keyboard-inventory.php',
                'includes/taxonomies/*.php',
                'includes/lib/wordset-grammar.php',
                'includes/lib/mutation-job-state.php',
                'includes/user-roles/*.php',
                'includes/login-window.php',
                'includes/family-profile*.php',
                'includes/lib/family-profile-avatars.php',
                'js/family-profiles.js',
                'includes/privacy.php',
                'includes/admin/privacy-cleanup-health.php',
                'includes/teacher-classes.php',
                'includes/admin/teacher-classes-page.php',
                'includes/wordset-isolation.php',
                'includes/user-progress.php',
                'includes/user-progress-schema.php',
                'includes/user-study-recommendations.php',
                'includes/lib/database-transactions.php',
                'includes/wordset-templates.php',
                'includes/cli/class-ll-tools-cli-command.php',
            ],
            'tests' => [
                'tests/Integration/AssetEnqueueTest.php',
                'tests/Integration/SemanticMarkShortcodeTest.php',
                'tests/Integration/TemplateLoaderTest.php',
                'tests/Integration/WordPublishAudioRequirementTest.php',
                'tests/Integration/AdminQuizCountSnapshotTest.php',
                'tests/Integration/WebpOptimizerSummaryTest.php',
                'tests/Integration/WordsWithoutQuizzableCategoryAdminTaskTest.php',
                'tests/Integration/WordsetAdvancedGrammarSettingsParityTest.php',
                'tests/Integration/WordsetGrammarRewriteJobTest.php',
                'tests/Integration/WordsetGrammarRewriteReliabilityTest.php',
                'tests/Integration/LoginWindowLoginTest.php',
                'tests/Integration/LoginWindowRegistrationTest.php',
                'tests/Integration/MultisiteRegistrationAndMaintenanceTest.php',
                'tests/Integration/TeacherClassesTest.php',
                'tests/Integration/WordsetIsolationMigrationTest.php',
                'tests/Integration/UserProgressRecommendationTest.php',
                'tests/Integration/DatabaseTransactionOwnershipTest.php',
                'tests/e2e/specs/maintenance-doc-contracts.spec.js',
                'tests/bin/wordpress-test-core.sh',
                'tests/e2e/specs/test-runner-contracts.spec.js',
            ],
        ],
        'public-quiz-flashcards' => [
            'description' => 'Public quiz pages, flashcard payloads, shell rendering, and practice/listening flows.',
            'load_when' => 'A change touches quiz pages, flashcard AJAX payloads, option constraints, listening mode, or public quiz assets.',
            'signals' => [
                'quiz page',
                'cancel deferred quiz',
                'flashcard',
                'flashcard bootstrap',
                'llToolsFlashcardsData',
                'llToolsFlashcardsMessages',
                'practice mode',
                'continuous filtered session',
                'pre-results continuation',
                'learning mode',
                'learning set rotation',
                'category heading gives away answers',
                'listening mode',
                'answer option',
                'option label',
                'wrapped caption',
                'max options',
                'viewport padding',
                'prompt card',
                'embed route',
                'quiz popup',
                'blank practice button',
                'correct-answer sound',
                'confetti',
                'audio feedback',
                'audio visualizer lifecycle',
                'feedback media byte ranges',
                'no-transform',
                'gender mode',
                'self check',
                'quiz catalog',
                'catalog warmup',
                'll_quiz_pages_catalog_warmup',
            ],
            'invariants' => [
                'Do not hydrate all words when a count or bounded candidate pool is enough.',
                'Keep ll_get_words_by_category() payload fields stable for option safety.',
                'Accepted answers play feedback independently of prompt timing. Feedback starts within the answer gesture, transition timers wait for playback onset, and failure still replays the captured wrong-answer prompt. Playback requests, fades and feedback callbacks must be cancelled on replacement, close or session change.',
                'Persistent feedback media errors/watchdog stalls reload the same element on the next answer gesture, never permanently silencing later rounds; flashcard-feedback-recovery-native.spec.js covers native failure and decoded waveform recovery.',
                'Visualizer AudioContext.resume continuations must remain scoped to the active playback request; stop, pause or replacement cancels pending starts before they schedule animation.',
                'Right/wrong feedback MP3 byte ranges must remain untransformed through the CDN/origin; package media/.htaccess and use the explicit-target range checker before claiming delivery correctness.',
                'One pointer gesture is one answer across card reflow: suppress the subsequent pointer-generated click even if it targets a different card, but preserve keyboard and accessibility clicks.',
                'Learning questions suppress the category heading while choices are pending and when their displayed answer choices mix categories, including after header restoration. Ready same-category questions and introductions retain their heading. Fresh client Learning sets prefer least recently studied loaded words without rebuilding active sets.',
                'Image-plus-text option admission measures hidden cards in normal flex flow, including the incoming caption. Share Cards.getOptionContentBounds() with image fitting so prompt offsets, content padding and the visual viewport remain authoritative; remeasure captions after shrinking media and retain at least two choices.',
                'Localize flashcard data and message globals once on their dependency-owning handles; do not duplicate assignments on main or mode handles.',
                'Inline quiz startup shows loading and binds Close before asynchronous audio/category preparation; first-launch failures offer scoped Retry, replacement chunks retain previous results, and closed-session responses cannot revive the popup or clear a newer launch guard.',
                'Anonymous public surfaces should remain cache-aware and nonce-safe.',
                'Quiz page creation and repair use ll_tools_quiz_page_store_category_meta to verify every canonical identity value with fresh readback; an unchanged metadata write returning false differs from a failed write and must not stop a valid retry. Caught identity failure removes only the newly created post and verifies removal; cleanup failure retains its ID in error data.',
                'Page reconciliation keeps its advisory lease through durable checkpoint and notifications. Expected-state compare-and-swap must preserve a newer queued generation; failed database reads or page mutations stop without cursor advancement.',
                'Bounded practice transport chunks form one logical session: keep full logical IDs separate from current hydration IDs, append one verified chunk serially before results, preserve cumulative score/replay/progress state, and emit completion only after the final chunk.',
                'Durable flashcard pages use exact-generation cleanup fencing, retire before deletion, and hold the scope lease across each bounded read; scheduled callbacks must not revive missing or retiring state.',
                'Flashcard payload locale admission follows the active public language switcher locales, including bundled translations without WordPress core packs. Scope resolution and workers preserve that locale and restore the original locale/text domain on failure; never silently hydrate an English scope for a public-only locale.',
                'Flashcard schema creation and upgrades run only at activation or from tests, CLI, cron, or a capability-bearing admin request, never from an anonymous page or public AJAX request.',
                'Anonymous cache misses use atomic admission and key-independent expiring client leases; keep public multi-category hydration serial, retain loading state across bounded warming retries, and bound plus proportionally charge large candidate scopes.',
                'Quiz catalog refreshes keyset-page generation chunks, serialize state resets behind the scope lock, fence writes by lock token plus durable generation, and atomically publish only a complete validated manifest; with no usable latest snapshot, preserve and finish one valid partial generation across epoch drift, but reset builder-token-incompatible pre-deploy chunks.',
                'Empty stale snapshots do not justify discarding the only advancing quiz-catalog generation. Workers suppress persistent derived category/count/gender/aspect/default-wordset/eligibility transients, AJAX/manual continuations suppress unrelated cron work, and signed no-JavaScript refreshes advance one bounded batch; public cold reads never run the synchronous full rebuild helper.',
            ],
            'sources' => [
                'includes/shortcodes/flashcard-widget.php',
                'includes/lib/flashcard-payload-materializer.php',
                'includes/lib/quiz-sampling.php',
                'includes/flashcard-shell.php',
                'includes/pages/quiz-pages.php',
                'includes/pages/embed-page.php',
                'includes/shortcodes/quiz-pages-shortcodes.php',
                'includes/taxonomies/word-category-taxonomy.php',
                'includes/lib/image-aspect.php',
                'includes/lib/complete-source-reads.php',
                'includes/lib/public-ajax-resource-guards.php',
                'templates/flashcard-widget-template.php',
                'templates/quiz-page-template.php',
                'js/flashcard-widget/*.js',
                'js/flashcard-widget/modes/learning.js',
                'js/flashcard-asset-loader.js',
                'media/.htaccess',
                'js/wordset-pages.js',
                'js/quiz-pages*.js',
                'css/flashcard/*.css',
                'css/quiz-pages*.css',
            ],
            'tests' => [
                'tests/Integration/Flashcard*Test.php',
                'tests/Integration/QuizSamplingTest.php',
                'tests/Integration/ListeningAvailabilityTest.php',
                'tests/e2e/specs/lesson-mode-availability.spec.js',
                'tests/Integration/PublicAjaxResourceGuardTest.php',
                'tests/Integration/QuizPagePostTypeTest.php',
                'tests/Integration/PageReconciliationWorkerTest.php',
                'tests/Integration/QuizPageFailOpenMaintenanceTest.php',
                'tests/Integration/QuizPagesShortcode*Test.php',
                'tests/Integration/PromptCardQuizPayloadTest.php',
                'tests/Integration/CategoryPrivacyAccessTest.php',
                'tests/e2e/fixtures/seed-private-wordset-access.php',
                'tests/e2e/specs/private-wordset-access-wp.spec.js',
                'tests/e2e/specs/private-wordset-fixture-counts.spec.js',
                'tests/Integration/DefaultQuizWordsetResolutionTest.php',
                'tests/Integration/ImageAspectNormalizationEligibilityTest.php',
                'tests/Integration/SecurityHardeningRegressionTest.php',
                'tests/e2e/specs/quiz-*.spec.js',
                'tests/e2e/specs/flashcard-*.spec.js',
                'tests/e2e/specs/audio-visualizer-lifecycle.spec.js',
                'tests/e2e/fixtures/seed-flashcard-widget-start.php',
                'tests/bin/check-feedback-media-ranges.cjs',
                'tests/e2e/specs/wordset-pages-listening-launch.spec.js',
                'tests/e2e/specs/practice-option-constraints.spec.js',
                'tests/e2e/specs/learning-set-rotation.spec.js',
                'tests/Integration/WordsetDailyLearnTest.php',
                'tests/e2e/specs/wordset-curriculum-levels.spec.js',
                'tests/e2e/specs/listening-*.spec.js',
            ],
        ],
        'wordset-vocab-manager' => [
            'description' => 'Wordset pages and buttons, lazy cards, search, progress Select all launches, editor/settings UI, recorder queue overviews, vocab lessons, word grid, and bounded ranked-word lists.',
            'load_when' => 'A change touches public wordset pages or buttons, category shells, search, progress activity launches, recommendations, editor rows, recorder queue overview/settings, vocab lesson cards, or a ranked reference collection.',
            'signals' => [
                'wordset page',
                'wordset manager',
                'split category',
                'published 0 words',
                'category shell',
                'curriculum levels',
                'daily Learn goal',
                'level review intervals',
                'lazy card',
                'sparse category registry',
                'ID-only lazy shell',
                'advanced settings summary',
                'advanced grammar settings',
                'grammar symbols',
                'grammar label rewrite',
                'category ordering',
                'manual category order',
                'vocab lesson timestamp aggregate',
                'category prerequisites',
                'category settings privacy',
                'hidden categories',
                'unhide lesson',
                'll_user_study_set_category_hidden',
                'prerequisite choice spacing',
                'language bar over a lesson popup',
                'section-atomic settings',
                'staff pending-transcription search',
                'recording_text',
                'data-ll-expected-card-count',
                'vocab lesson',
                'guest lesson columns',
                'll_vocab_lesson_wordsets',
                'stale vocab wordset IDs',
                'vocab lesson category sync',
                'password-protected vocab lesson',
                'post_password_required',
                'll_tools_filter_viewable_vocab_posts',
                'shortcode vocabulary privacy',
                'lesson grid cold admission',
                'checkpoint_failed',
                'lesson preparation timeout',
                'invalid cursor Retry',
                'focused recorder JSON deadline',
                'effective image aggregate',
                'wordset-owned image copy',
                'll_tools_effective_word_image_presence_sql',
                'inactive category deletion',
                'category delete job',
                'word grid',
                'ranked word list',
                'll_ranked_word_list',
                '_ll_tools_word_rank',
                'word editor',
                'copy word',
                'split word',
                'word copy receipt',
                'inline edit',
                'category search',
                'search background worker',
                'incremental word indexing',
                'progress summary',
                'progress scroll jump',
                'progress layout shift',
                'load more words',
                'progress-filtered selection launch',
                'progress Select all',
                'single-flight progress launch',
                'll_user_study_selection_launch_plan',
                'candidate_word_ids',
                'wordset_progress_bounded_start',
                'exact-candidate snapshot',
                'complete filtered ID snapshot',
                'active launch request abort',
                'flashcard launch cancellation',
                'cancelFlashcardLaunch',
                'bounded Learning launch',
                'bounded selection plan',
                'continuous filtered session',
                'pre-results continuation',
                'saved progress sort',
                'saved recent sort',
                'summaryCountsDeferred',
                'll_tools_wordset_page_get_server_main_sort',
                'recommendations',
                'large wordset first paint',
                'wordset buttons',
                'll_wordset_buttons',
                'anonymous lesson count',
                'resumable aggregate',
                'recorder queue overview',
                'queue summary lazy loading',
                'recorder summary generation',
                'per-category recorder summary cache',
                'recorder summary prewarm',
                'll_tools_wordset_page_get_recorder_queue_cached_overview',
                'll_tools_wordset_page_schedule_recorder_queue_summary_warmup',
                'll_tools_word_audio_parent_category_cache_bumped',
                'll_tools_recorder_config_saved',
                'll_tools_wordset_page_get_recorder_queue_summary_generation',
                'll_tools_recorder_queue_summaries',
                'll_tools_wordset_recorder_queue_summaries',
            ],
            'invariants' => [
                'Managed category search runs only through an independently scheduled bounded CLI worker; search requests cannot build or enqueue work in background-only mode. Ordinary word changes advance source epochs and replace only that word under a proven current generation and owner lease; conflicts or incomplete scopes retain the bounded full-rebuild fallback.',
                'Large wordsets are production data; first paint must stay bounded.',
                'Authorized private wordset navigation remains available as hydrating cards when the public manifest is absent. Keep manifest_found false, require complete current visibility, never publish provisional counts or private shared markup, and add no word/audio scans to this fallback.',
                'Vocabulary lesson roots must fill flex-based theme wrappers independently of guest/staff controls; vocab-lesson-theme-width.spec.js guards responsive columns before and after hydration.',
                'Use shell cards, paged editor rows, ID queries, and lazy hydration before full word/media hydration.',
                'Keep the complete browser category registry sparse, use ID-only lazy category shell references, and retain bounded content-shell metadata needed by unloaded-content search.',
                'Curriculum levels use the full prerequisite graph and the authorized lesson catalog. Per-level review intervals and due counts are independent of word mastery. The native catalog still owns search, category navigation and quiz launches.',
                'Search and progress summaries should use bounded or materialized data paths.',
                'Progress word continuations retain existing row DOM and page height, build only missing rows in the active sort order, and preserve the visible row offset when inserting above it; wordset-page-progress-loading.spec.js guards repeated desktop/mobile document scrolling and paging recovery.',
                'Logged-in broad or progress-filtered selections use one capped ID-only launch plan and candidate-specific transport hydration. Progress-table Select all reuses a complete signature-matched filtered-page ID snapshot, invalidates it on every analytics refresh and progress/star mutation, and expires time-dependent Older/Last snapshots after one minute from request start. Visible Progress analytics refresh hourly and on stale-tab return. Send canonical IDs as one scalar candidate_word_ids field; the server intersects that exact snapshot with current renderable wordset/category membership without reapplying the progress criterion.',
                'Progress-table Select all launch orchestration is single-flight from exact-ID acquisition through plan, current-chunk hydration, and flashcard commit. Open the popup/loader synchronously, disable conflicting controls, actively abort the current ID/plan/hydration request after dismissal or stale scope, token-fence callbacks and retries, retain loading through commit, and expose one unchanged inline Retry specification after failure.',
                'Every wordset-page flashcard entry point shares one launch owner and token. Starting a replacement or closing the popup aborts the tracked request, fences every retry, callback, UI mutation, and commit, settles Repeat/Continue and bounded-continuation guards, and allows only the newest launch to alter session state.',
                'ID-only analytics and planner filters read starred IDs without repairing the complete saved category state. Effective presentation metadata is user-invariant and cached by explicit schema plus wordset and structural/content epochs so routine releases and different users share warm results.',
                'Keep category-owned queues contiguous and largest-first, then order runnable chunks by fewest categories, fullest word count, and stable original order so the first card needs the fewest hydration requests without sacrificing complete unique coverage. Fresh Learning selections prioritize unseen/least recently studied targets before these hydration optimizations, including exact Progress IDs and across compatible presentation groups.',
                'Practice appends verified chunks serially inside one logical session before final results. Bounded Learning uses presentation- and aspect-compatible 8-15-word chunks across at most eight categories, keeps exact targets distinct from compatible fillers, never falls back to complete-category hydration, and advances later chunks through results-screen Next rather than continuous Practice continuation.',
                'When analytics is deferred, saved progress/recent category sorts keep canonical initial/lazy offsets, preserve the browser preference, and reorder only after the summary-only aggregate arrives.',
                'Filter categories already proven ineligible before content summaries, bulk-prime exact term/lesson/owner candidates, and do not repeat flat taxonomy membership queries per word.',
                'Settings routes enqueue only their required runtime; plain tools and the hub skip the main wordset-page monolith and locale sorter, while advanced keeps only its dedicated manager dependencies.',
                'Learner category hiding is a per-user preference. Hidden Categories uses the standard card previews and retains unhidden cards in the current page so the learner can reverse an action. The lesson and wordset controls set one desired state under the user-data write lock; general settings saves preserve that list.',
                'The settings hub uses a stored-value Advanced summary; category ordering catalogs, font discovery, and answer-option preview sampling run only inside the opened Advanced tool.',
                'Complete stored manual category orders skip lesson reads. Missing categories use 200-ID SQL aggregate batches with first category-meta semantics and deterministic local-date/ID selection of the UTC timestamp; never hydrate every published lesson to build the baseline.',
                'Frontend Advanced settings and the legacy taxonomy form share one category-ordering save boundary: validate mode, registry, manual order, prerequisite payload, and cycles before writes; verify/restore all three category meta keys on failure; and preserve unrelated settings with a partial-success warning.',
                'Recorder queue overviews select one recorder and hydrate compact category summaries in bounded batches; the stream generation keys ordered category identities and scope, while content changes invalidate per-category cards without restarting the stream.',
                'Recorder manager and recording-shortcode overviews share the cached structural category catalog and authenticated summary pipeline; the manager starts with one three-category request and automatically advances one serial six-category batch while its dedicated end sentinel remains in or just below the viewport. Active manager batches show named shimmer cards; later identities remain lightweight hidden markers, normal operation has no visible loaded-count or Load more UI, and failures pause behind Retry. The shortcode separately shows at most three identity-free shells plus an overflow cue. Keep the twenty-category operator cap explicit and remove resolved-empty categories.',
                'The no-category recording-shortcode route is category-neutral: do not hydrate a focused queue, render progress or a visible category selector, or auto-open New Word. Category cards navigate to dedicated focused pages whose back link returns to the overview.',
                'Staff pending-transcription search requires at least three characters and uses capped published word/audio candidate queries; it identifies cards without exposing transcription text or entering anonymous shared caches.',
                'Deferred normal vocab lessons hydrate at most six content-aware shells, cap initial placeholder DOM at sixty cards, and use one remainder card for larger exact cached counts.',
                'Vocab lesson templates check current password access before grid, guest nonce, or print output; grid AJAX independently checks it before cache/paged access, including warm protected payloads. Unlocked visitors retain access, but password-bearing lesson HTML cannot enter shared public static files.',
                'word_grid and published word_audio selectors share ll_tools_filter_viewable_vocab_posts; the single-post helper delegates to it. Batch raw memberships, resolve distinct visibility once, preserve accessible shared memberships, and fail closed when source completeness cannot be proved. Incomplete grids return HTTP 503/visibility_unavailable and cannot publish successful empty grid/page/static HTML caches.',
                'Anonymous paged lesson misses reserve lesson/client budgets before order work; completed page hits bypass order scans and admission. Default lesson budgets scale to bounded scan/page work, explicit limits remain exact, and only durable checkpoints acknowledge preparation progress; failed storage returns retryable checkpoint_failed.',
                'Lesson preparation has overall and no-progress deadlines that clear polling and generation-fence pending reads. One invalid cursor automatically restarts; a repeated rejection exposes a fresh-cursor replacement Retry while rendered/copied cards and focus survive.',
                'Image-qualified vocab counts keep compact relationship aggregates while materializing one target-wordset set of eligible isolated-copy source IDs; never correlate owner/source postmeta scans per candidate word.',
                'Recorder queue summaries use durable scoped content, recorder structure, recording-type, and structural category epochs; the structural category epoch invalidates wordless sibling eligibility without coupling cards to ordinary post saves, and request-local core cache tokens are not durable invalidators.',
                'Recorder catalog, category-map, and summary cache identities include the selected recorder\'s effective manage_options private-category bypass so role demotion cannot retain private names, counts, previews, or eligibility.',
                'Recorder summary cards publish only exact cumulative totals after every applicable canonical word/image, legacy missing-audio, and prompt-card scan exhausts; keep partial work as neutral loading state, and preserve the focused hydrator\'s per-word and ownerless-image fallbacks for legacy empty category configuration.',
                'The site-wide legacy missing-audio option has no collision-safe wordset identity: isolated recorder catalogs, summaries, and focused queues ignore it without hydration, while isolation-disabled queues retain the bounded resumable fallback.',
                'Focused recorder queues page canonical word/image candidates, applicable legacy missing-audio rows, and prompt cards after eligibility; every raw scan is bounded and resumable.',
                'Client recorder cursors are expiring HMAC tokens bound to viewer, recorder, wordset, category, filters, requested page, page size, and structural/type epochs; require canonical unpadded Base64URL segments, never trust raw request IDs or offsets, fence pre-change isolated legacy rows through a source-mode context reset, and let the stable cursor survive expected audio/hide mutations between batches.',
                'A queue_cursor rejection rebases to page one with cursor_rebased and reset_queue instead of using numeric offsets; empty responses with has_more remain continuable, and nonincremental legacy/prompt same-page continuation state preserves cumulative page_items.',
                'Never return has_more with an unusable token: expose continuation_unavailable and stop automatic continuation; browser continuation requests are selected-category-generation scoped so late prior-category responses cannot alter the active queue.',
                'Focused recorder read deadlines include response-body JSON parsing; localize native failures, retain the buffered prompt/cursor for explicit retry, and keep read recovery separate from ambiguous recording/draft writes.',
                'Recorder summary preview slots require renderable items and remain pending while bounded refill work may still produce useful candidates.',
                'Global vocab-lesson settings and cron syncs queue the durable reconciliation job; each continuation must cap cleanup rows and one wordset category cursor.',
                'Generated-page mutation inventories require complete uncached source reads. Existing-page update/restore and canonical identity writes must verify success and readback; failures remain retryable and invalidate caches after partial mutation, rather than advancing the worker cursor. Caught identity failure removes only a post created by that call, verifies removal and reports an unconfirmed cleanup ID; existing/restored pages remain intact.',
                'Page reconciliation keeps its advisory lease through durable checkpoint and notifications. Expected-state compare-and-swap must preserve a newer queued generation; failed database reads or page mutations stop without cursor advancement.',
                'Enabled vocab-lesson wordsets resolve through one set-based existing-term query that preserves configured order and fails open without read-time writes; wordset create/delete mutations own physical stale-ID pruning under the auto-sync suppression guard.',
                'Interactive category deletion uses one wordset-scoped persisted job, bridges the previous per-category lock namespace with a rollback-expiring marker, transactionally revalidates both lease rows on state writes, saves before mutation, reconciles remaining rows after interruption, and keeps Continue/Retry visible until completion.',
                'Word-grid bulk edits prepare rollback chunks before mutation, revalidate persisted targets, fence state writes by lease, verify mutation/restore readback, and delete expired chunks in bounded scheduled batches.',
                'Frontend Copy/Split Word retains recordings by default. Explicit moves require current source and recording access, and saved per-user request receipts prevent repeating an ambiguous mutation; partial copies remain reviewable.',
                'Split Category has one form owning both checked word IDs and destination, preserves post status, validates source membership before category creation, and requires explicit all-filtered selection. Successful moves open the destination editor with an exact count.',
                'Copy/Split is available in the shared word editor popup and manager table. Popup triggers carry their wordset nonce; unsaved edits block copying, the nested native dialog owns keyboard focus, and completion removes moved recordings and invalidates detached editor markup.',
                'Ranked reference collections query one exact-category page, cap it at 100 words, order by the allowlisted numeric rank meta plus ID, and bulk-collect audio only for displayed IDs; rank imports accept only bounded caller-supplied rows and exact ID/title resolution.',
                'Wordset catalogs share only detected aspect ratios in one ten-minute snapshot keyed by the exact requested category set, authoritative aspect versions and statistics arguments. Visibility and configured image/ratio gates remain live; bounded version reads synchronize stale term metadata before getters and fence publication. Misses bypass per-category usage/statistics transients, while request/object caches and explicit admin persistent caches remain active.',
                'Public wordset-button counts use bounded keyset discovery plus resumable prompt-card and raw-word budgets; partial generations are never authoritative, anonymous last-known-good HTML remains structurally scoped, and a cold anonymous response is non-cacheable with signed status-only polling that schedules rather than executes worker scans.',
            ],
            'sources' => [
                'includes/lib/wordset-category-search-*.php',
                'includes/lib/wordset-curriculum.php',
                'includes/lib/wordset-level-*.php',
                'includes/lib/public-aggregate-worker.php',
                'docs/PUBLIC_AGGREGATE_MAINTENANCE.md',
                'docs/WORDSET_SEARCH_MAINTENANCE.md',
                'docs/WORDSET_PROGRESS_SELECTION.md',
                'includes/pages/wordset-pages.php',
                'includes/lib/content-routes.php',
                'includes/taxonomies/wordset-taxonomy.php',
                'includes/lib/wordset-grammar.php',
                'includes/lib/mutation-job-state.php',
                'includes/pages/wordset-editor.php',
                'includes/taxonomies/word-category-taxonomy.php',
                'includes/pages/vocab-lesson-pages.php',
                'includes/lib/vocab-lesson-activities.php',
                'docs/LESSON_ACTIVITIES.md',
                'includes/user-progress.php',
                'includes/user-progress-schema.php',
                'includes/user-study-recommendations.php',
                'includes/lib/database-transactions.php',
                'includes/lib/image-aspect.php',
                'includes/lib/complete-source-reads.php',
                'includes/user-study.php',
                'includes/wordset-isolation.php',
                'includes/post-types/word-image-post-type.php',
                'includes/lib/word-grid-bulk-operations.php',
                'includes/lib/word-copy.php',
                'includes/lib/recording-metadata.php',
                'includes/shortcodes/wordset-*.php',
                'includes/shortcodes/word-grid-shortcode.php',
                'includes/lib/ipa-keyboard-analysis.php',
                'includes/lib/ipa-keyboard-inventory.php',
                'includes/shortcodes/word-audio-shortcode.php',
                'includes/shortcodes/ranked-word-list-shortcode.php',
                'includes/shortcodes/audio-recording-shortcode.php',
                'templates/wordset-page-template.php',
                'templates/vocab-lesson*.php',
                'js/wordset-*.js',
                'js/study-mutation-retry.js',
                'js/word-grid.js',
                'js/word-edit-modal.js',
                'js/word-copy-dialog.js',
                'css/word-copy-dialog.css',
                'js/vocab-lesson*.js',
                'js/audio-recorder.js',
                'js/audio-loudness.js',
                'css/wordset-pages.css',
                'css/wordset-levels.css',
                'css/ranked-word-list.css',
                'css/vocab-lesson*.css',
                'css/language-switcher.css',
                'css/recording-interface.css',
            ],
            'tests' => [
                'tests/Integration/Wordset*Test.php',
                'tests/Integration/ContentRoutesTest.php',
                'tests/Integration/ImageAspectNormalizationEligibilityTest.php',
                'tests/Integration/PublicAggregateWorkerTest.php',
                'tests/Integration/VocabLesson*Test.php',
                'tests/Integration/PageReconciliationWorkerTest.php',
                'tests/Integration/QuizPageFailOpenMaintenanceTest.php',
                'tests/Integration/VocabLessonPasswordAccessTest.php',
                'tests/Integration/VocabShortcodePrivacyTest.php',
                'tests/Integration/WordAudioCapabilityRegressionTest.php',
                'tests/Integration/CategoryPrivacyAccessTest.php',
                'tests/Integration/UserStudyAnalyticsTest.php',
                'tests/Integration/CanonicalWordImageReadPathsTest.php',
                'tests/Integration/WordGrid*Test.php',
                'tests/Integration/WordCopySplitTest.php',
                'tests/Integration/MutationJobReliabilityTest.php',
                'tests/Integration/RecordingMetadataWriteTest.php',
                'tests/Integration/SplitWordReturnFlowTest.php',
                'tests/e2e/specs/word-copy-dialog.spec.js',
                'tests/e2e/specs/word-copy-popup.spec.js',
                'tests/e2e/specs/wordset-category-split.spec.js',
                'tests/e2e/fixtures/seed-wordset-category-split.php',
                'tests/Integration/WordCopyPopupTest.php',
                'tests/e2e/specs/frontend-recording-tools-wp.spec.js',
                'tests/e2e/fixtures/seed-frontend-recording-tools.php',
                'tests/Integration/RankedWordListShortcodeTest.php',
                'tests/Integration/WordsetPageLazyCardsAjaxTest.php',
                'tests/Integration/AudioRecorderUiLayoutMarkupTest.php',
                'tests/Integration/WordsetRecorderQueueOverviewResourceTest.php',
                'tests/e2e/specs/wordset-*.spec.js',
                'tests/e2e/specs/vocab-lesson-*.spec.js',
                'tests/e2e/specs/vocab-lesson-deferred-grid.spec.js',
                'tests/e2e/specs/wordset-study-save-recovery.spec.js',
                'tests/e2e/specs/audio-recorder-category-switch.spec.js',
            ],
        ],
        'recording-media-transcription' => [
            'description' => 'Audio recording, media admin/imports, IPA/transcription manager, matching, WebP optimization, and media helpers.',
            'load_when' => 'A change touches recordings, audio uploads, transcription rows, IPA matching, generated media assignment, or WebP optimizer queues and visibility.',
            'signals' => [
                'audio recorder',
                'recording interface',
                'audio upload',
                'audio processor',
                'audio processor tab counts',
                'orphaned media',
                'bounded delete queue',
                'delete receipt',
                'recording type',
                'transcription manager',
                'transcription review',
                'my recordings',
                'recording history',
                'IPA keyboard',
                'review note',
                'media matching',
                'word audio',
                'word image',
                'prompt audio',
                'WebP optimizer',
                'optimizer viewer scope',
                'optimizer queue cache',
            ],
            'invariants' => [
                'New-word preparation receipts scope exact replays to the original request. Terminal recovery may download retained audio locally. Verify the revision before skipping an unchanged canonical text write.',
                'Initial admin loads should be paged/lazy; validation can be deeper but must be explicit.',
                'The admin maintenance notice reads only a current per-viewer exact quiz-count snapshot. Missing/stale results show pending; cron keysets categories and waiting-audio drafts with bounded eligibility/prompt-reference budgets, retaining the previous complete snapshot through failures. Registered cron delivery advances at most 20 separately checkpointed steps, checking a two-second deadline between steps; an admitted step finishes, and direct calls stay one step. Explicit Words filtering keeps its synchronous semantics.',
                'Global IPA review/validation notices use one aggregate driven by flagged metadata IDs. Duplicate boolean flags collapse, but any matching serialized validation row still counts; retain distinct recording counts and current published parent/wordset/privacy semantics.',
                'IPA keyboard symbols and letter aids share a whole-wordset snapshot built by bounded recording pages. Modal reads never derive a page-limited inventory; keep compatible last-complete data during refresh, hide incompatible mode/language snapshots, and apply manual maps and blocklists live.',
                'Audio Processor tab totals use scoped SQL aggregates without recording hydration; paged responses must not replace exact badges with page sizes or lower bounds.',
                'Orphaned media cleanup must verify recording paths, preserved originals, prompt audio URLs, attachments and thumbnail references before returning candidates. Failed reference queries cannot replace a completed scan or authorize removal.',
                'Publishing words may be blocked without published word_audio depending on category config.',
                'Autosave/editing flows should avoid page refreshes after successful saves when practical.',
                'Prepared recorder text writes serialize within a page and compare canonical revisions under a connection-owned word lock. Keep local drafts/audio through conflict review; Audio Save verifies the revision even without new edits. Timestamped creation IDs bind immutable requests to durable database receipts: replay completed responses, never pending/expired creation, and keep receipts out of evictable object caches.',
                'Recorder category reads bound fetch plus JSON body parsing, retain the buffered prompt/cursor on failure, show localized read errors, and generation-fence responses after category changes; creation retries require the same receipt identity and uploads are never automatically replayed.',
                'Transcription Manager view transitions must preserve and settle original-scope drafts before replacing rows; failed saves cancel deferred navigation, stale reads cannot overwrite the current view, and only reads expose deadline retry.',
                'Local word-grid transcription promises retain their own abort controller; callbacks from a canceled request cannot update status, abort, or clear a replacement job.',
                'Frontend transcription review uses explicit managed-wordset and object access before media resolution; field revisions and verified storage prevent silent stale edits. The transcription settings route remains provider configuration only.',
                'My recordings is read-only and current-speaker-only. Effective speaker attribution overrides upload author, prompt history requires the canonical attachment pointer, and expiring keyset cursors bind user and wordset. Recheck assignment and category privacy on every bounded request.',
                'Automatic audio/image matching must use the bounded normalized-title index before applying the existing confidence gate; never hydrate every image in a selected category during an upload request.',
                'Bulk and individual recording deletions share one UI mutation fence, use bounded concurrency and deadlines, and reconcile ambiguous retries through a short-lived capability-checked deletion receipt.',
                'Recording deletion receipts retain pending, post-deleted, retained cleanup-failure, and terminal phases plus uploads-root-safe cleanup paths; bounded scheduled retries finish file and parent cleanup before terminal publication.',
                'IPA Keyboard lesson links query only the bounded requested category IDs (100 default, 250 hard maximum) instead of scanning every published vocabulary lesson.',
                'The global WebP notice reads a complete per-viewer snapshot or pending state; only its bounded background worker builds the summary (25 images per step, up to 20 steps per cron delivery with a two-second deadline checked between steps). Summary repair uses its own one-hour TTL; the explicit optimizer queue/page retains its synchronous behavior and two-minute cache.',
                'WebP optimizer queues, focused rows, summaries, and filter labels require current post, attachment, wordset-owner, and category visibility before resolving media details. Queue cache identity includes viewer capabilities, managed wordsets, and privacy epochs; discard an index if its scope changes during construction.',
            ],
            'sources' => [
                'includes/shortcodes/audio-recording-shortcode.php',
                'includes/lib/recorder-mutations.php',
                'includes/admin/uploads/*.php',
                'includes/admin/audio-*.php',
                'includes/admin/orphan-media-admin.php',
                'includes/lib/admin-quiz-counts.php',
                'includes/lib/webp-optimizer-summary.php',
                'includes/lib/webp-optimizer-queue.php',
                'includes/lib/complete-source-reads.php',
                'includes/post-types/words-post-type.php',
                'includes/taxonomies/word-category-taxonomy.php',
                'includes/admin/recording-types-admin.php',
                'includes/admin/prompt-audio-import-admin.php',
                'includes/admin/ipa-keyboard-admin.php',
                'includes/lib/ipa-keyboard-analysis.php',
                'includes/lib/ipa-keyboard-inventory.php',
                'includes/pages/wordset-transcription-review.php',
                'includes/lib/recording-history.php',
                'includes/lib/recorder-mutations.php',
                'includes/lib/recording-metadata.php',
                'includes/admin/image-webp-optimizer-admin.php',
                'includes/wordset-isolation.php',
                'includes/lib/ll-matching.php',
                'includes/lib/audio-originals.php',
                'includes/lib/image-*.php',
                'includes/lib/database-transactions.php',
                'js/audio-*.js',
                'js/ipa-keyboard-admin.js',
                'js/wordset-transcription-review.js',
                'js/word-grid.js',
                'js/recording-history.js',
                'css/wordset-transcription-review.css',
                'css/recording-history.css',
                'js/image-webp-optimizer-admin.js',
                'css/recording-interface.css',
                'css/audio-*.css',
                'css/ipa-keyboard-admin.css',
                'css/image-webp-optimizer-admin.css',
            ],
            'tests' => [
                'tests/Integration/Audio*Test.php',
                'tests/Integration/OrphanMediaAdminTest.php',
                'tests/Integration/AdminQuizCountSnapshotTest.php',
                'tests/Integration/WebpOptimizerSummaryTest.php',
                'tests/Integration/WordsWithoutQuizzableCategoryAdminTaskTest.php',
                'tests/Integration/DatabaseTransactionOwnershipTest.php',
                'tests/Integration/Recording*Test.php',
                'tests/Integration/RecorderMutationProtocolTest.php',
                'tests/Integration/Ipa*Test.php',
                'tests/Integration/WordsetTranscriptionReviewTest.php',
                'tests/e2e/specs/vocab-lesson-transcription-batches.spec.js',
                'tests/Integration/PromptAudioImportAdminTest.php',
                'tests/Integration/VocabShortcodePrivacyTest.php',
                'tests/Integration/WordAudioCapabilityRegressionTest.php',
                'tests/Integration/ImageWebpOptimizerAdminTest.php',
                'tests/Integration/ImageAspectNormalizationEligibilityTest.php',
                'tests/e2e/specs/audio-*.spec.js',
                'tests/e2e/specs/audio-recorder-category-switch.spec.js',
                'tests/e2e/specs/transcription-manager-*.spec.js',
                'tests/e2e/specs/wordset-transcription-review.spec.js',
                'tests/e2e/specs/recording-history.spec.js',
                'tests/e2e/specs/frontend-recording-tools-wp.spec.js',
                'tests/e2e/fixtures/seed-frontend-recording-tools.php',
            ],
        ],
        'automation-import-sync' => [
            'description' => 'Automation REST control plane, imports/exports, CLI helpers, site sync, and bulk jobs.',
            'load_when' => 'A change touches REST automation, import previews, metadata plans, site sync snapshots, remote apply flows, CLI resume files, or server-side job ownership and recovery.',
            'signals' => [
                'Category Video',
                'vocabulary slideshow',
                'automation rest',
                'rest authentication',
                'basic auth',
                'rest auth recursion',
                'site sync',
                'snapshot',
                'import preview',
                'export import',
                'category video',
                'picture audio slideshow',
                'browser MP4 WebM export',
                'STT metadata duplicate',
                'export append checkpoint',
                'bulk job',
                'CLI command',
                'sync id',
                'ensure sync ids',
                'remote apply',
                'readback',
                'lease',
                'mutation job state',
                'metadata plan',
                'pending_step',
                'recoveryRequired',
                'GET_LOCK',
                'CLI resume plan',
                'operation_fingerprint',
                'target_ids',
            ],
            'invariants' => [
                'REST should control, enqueue, and report status for heavy work rather than doing unbounded work inline.',
                'Lesson translation writes prefer IDs or explicit lookup=slug. Default filtered-title/slug compatibility scanning shares a 1000-row plus continuation budget across a maximum 100 items; source failures and unresolved over-budget names reject the entire write before mutation. GET/after catalog response shape remains separate.',
                'Site-sync snapshots must be paged for large wordsets; use ensure_sync_ids=0 and include_media=0 for lightweight read-only inspection.',
                'Category automation scope checks should use aggregate category-ID queries, not hydrate complete word or word-image collections.',
                'Admin and REST mutation paths require capability and nonce/auth checks.',
                'Import and metadata-plan steps use connection-owned MySQL advisory locks keyed by canonical job option identity. Read authoritative state after admission, fence checkpoint SQL by exact stored bytes plus CONNECTION_ID/IS_USED_LOCK, and release only the exact owner; unavailable locks or changed connections fail closed.',
                'File-backed export workers hold a per-token native flock sidecar through manifest publication; retain the sidecar so cleanup cannot split ownership, and never make unrelated jobs contend on a hash stripe. Bundle payload/attachment streams and STT CSV/JSONL restore persisted byte offsets before replay; positive short writes cannot advance the durable checkpoint.',
                'Bounded export preparation and batches fail on incomplete source reads before checkpoint publication. Failed reads evict touched post/term metadata, object and relationship caches plus query epochs so retry cannot reuse a cached empty result.',
                'Persist pending_step before import or metadata side effects and clear it only with the verified final checkpoint. A retained marker means uncertain applied work and blocks automatic replay and discard; import snapshots expose recoveryRequired with canResume/canDiscard false, and the UI offers Reload for readback.',
                'Process, discard, and import expiry cleanup share job ownership and revalidate stored status; import discard deletes state through the same exact-value SQL ownership fence. Error responses read current persisted state; do not report successful creation, completion, or discard when checkpoint storage fails.',
                'Bulk word-set CLI resume version 2 binds site/blog, wordset, field/value, and normalized scope filters to an operation fingerprint and freezes target_ids before mutation. Reject corrupt or mismatched existing state and legacy processed-only files; never reapply offset/limit to the shrinking remaining match set.',
            ],
            'sources' => [
                'includes/api/automation-rest.php',
                'includes/admin/category-video-export.php',
                'includes/lib/category-video-data.php',
                'includes/lib/complete-source-reads.php',
                'js/category-video-*.js',
                'css/category-video-export.css',
                'docs/CATEGORY_VIDEO.md',
                'includes/api/word-metadata-plan-rest.php',
                'includes/lib/site-sync.php',
                'includes/lib/mutation-job-state.php',
                'includes/lib/recording-metadata.php',
                'includes/taxonomies/word-category-taxonomy.php',
                'includes/admin/export-import.php',
                'includes/admin/category-video-export.php',
                'includes/lib/category-video-data.php',
                'js/category-video-export.js',
                'js/category-video-renderer.js',
                'css/category-video-export.css',
                'docs/CATEGORY_VIDEO.md',
                'includes/lib/export-job-files.php',
                'includes/lib/complete-source-reads.php',
                'includes/admin/bulk-word-import-admin.php',
                'includes/admin/site-sync-admin.php',
                'includes/cli/*.php',
                'bin/*.sh',
                'docs/REST_AUTOMATION.md',
                'docs/CLI_AUTOMATION.md',
                'docs/AI_DATA_CLEANUP.md',
                'js/export-import-admin.js',
                'js/site-sync-admin.js',
            ],
            'tests' => [
                'tests/Integration/AutomationRest*Test.php',
                'tests/Integration/CategoryVideoDataTest.php',
                'tests/e2e/specs/category-video-*.spec.js',
                'tests/Integration/RestPasswordAuthAdmissionTest.php',
                'tests/Integration/AutomationTranslationLessonLookupTest.php',
                'tests/Integration/SiteSyncTest.php',
                'tests/Integration/BulkWordImportAdminTest.php',
                'tests/Integration/AdminImport*Test.php',
                'tests/Integration/ExportWorkerReliabilityTest.php',
                'tests/Integration/CategoryVideoDataTest.php',
                'tests/e2e/specs/category-video-export.spec.js',
                'tests/e2e/specs/category-video-controller.spec.js',
                'tests/e2e/specs/category-video-admin.spec.js',
                'tests/Integration/ExportBundleRegressionTest.php',
                'tests/e2e/helpers/import-fixture-state.js',
                'tests/e2e/helpers/owned-fixture-file.js',
                'tests/e2e/helpers/request-guard.js',
                'tests/e2e/fixtures/request-guard-mu.php',
                'tests/e2e/specs/fixture-file-ownership.spec.js',
                'tests/Integration/Import*Test.php',
                'tests/Integration/MetadataUpdate*Test.php',
                'tests/Integration/MutationJobReliabilityTest.php',
                'tests/Integration/CliResumePlanTest.php',
                'tests/e2e/specs/admin-import-preview-undo.spec.js',
                'tests/e2e/specs/import-job-recovery.spec.js',
            ],
        ],
        'dictionary-i18n-cache' => [
            'description' => 'Dictionary search/browser, public i18n, language switcher, and static cache behavior.',
            'load_when' => 'A change touches dictionary search, dictionary cache, locale negotiation, public strings, or language switching.',
            'signals' => [
                'dictionary',
                'dictionary search',
                'dictionary browser',
                'public cache',
                'static cache',
                'public display variants',
                'cross-key cold work',
                'll_tools_public_static_cache_reserve_miss',
                'language switcher',
                'locale',
                'translation ready',
                'public UI strings',
                'tier2 public UI',
                'Loco Translate',
                'i18n manifest',
                'llms.txt',
                'AI crawler',
                'agent Markdown',
                'Markdown export',
                'JSON-LD',
                'Schema.org',
                'dictionary letter chunk',
                'WebMCP',
            ],
            'invariants' => [
                'Public dictionary search should avoid broad postmeta contains scans.',
                'Unicode letter browse uses exact generic/Turkic initial projections in the lookup table; require the completed bounded backfill and never fall back to a foreground title scan. Preserve a previously completed search generation during the additive browse-only backfill.',
                'Cold crawler exports require atomic client admission and exact-key ownership; failed source or epoch reads return non-cacheable retryable errors, and only complete bodies publish under the captured key.',
                'Anonymous live-search misses take the same-query build lock before atomic client admission and return retryable warming payloads while another builder owns the key.',
                'Static cache keys must be deterministic and locale-safe.',
                'Static display variants are finite: locale owns language variation, wordset/vocab routes ignore unused selectors, and content lessons retain only canonical interlinear/sources views. Nonempty book/extension selectors or oversized/nonscalar inputs bypass files without disabling normal dynamic rendering.',
                'Public static misses and dynamic display fallbacks share atomic client/site cold-work admission across keys. Completed, stale, and waited hits spend no budget; denial releases its exact rebuild owner and returns safe stale output or no-store HTTP 429 with Retry-After.',
                'Validated canonical content redirects bypass static HTML lookup and cold-miss admission before the existing redirect callback, preserving earlier locale/recovery/auth guards. Legacy bookmarks must neither spend build quota/acquire rebuild leases nor serve old cached HTML; canonical pages retain normal admission. ContentRoutesTest covers this boundary.',
                'Public dictionary entries, indexed filter aggregates, and static HTML exclude raw password-bearing content regardless of unlock cookies; explicit staff editing is a separate capability path.',
                'Public HTML publication and reads validate scoped generations plus exact-owner leases; failed invalidation quarantines reads until a successful purge, and old writers must not delete successor output.',
                'Overlapping purges retain independent active owners and sticky failures; only a successful full purge may clear its captured failure. Public initialization schedules legacy cleanup without scans/provider calls, and failed maintenance backs off durably.',
                'Public language-switcher choices must use nonce-protected POST forms rather than crawler-discoverable locale query links.',
                'User-facing strings must be translation-ready and discoverable by Loco Translate.',
                'Tier-2 public source policy must use named symbols or strict semantic regions, not numeric line ranges.',
                'Refresh and verify source/POT locations as well as gettext identities before selecting public strings; stale line references can misclassify unchanged keys.',
                'AI crawler exports must stay bounded and include anonymous public content only. Check raw privacy predicates rather than access helpers with user ID zero, exclude password-bearing posts regardless of cookies, and omit private linked labels and dictionary-letter fallback rows; discard a build when its cache generation changes.',
            ],
            'sources' => [
                'includes/post-types/dictionary-entry-post-type.php',
                'includes/lib/ai-crawler-support.php',
                'includes/lib/dictionary-*.php',
                'includes/lib/database-transactions.php',
                'includes/lib/public-aggregate-worker.php',
                'docs/PUBLIC_AGGREGATE_MAINTENANCE.md',
                'includes/lib/public-static-cache.php',
                'includes/lib/public-static-cache-lifecycle.php',
                'includes/lib/static-cache-maintenance.php',
                'docs/PRIVATE_HTML_CACHE_ROLLOUT.md',
                'includes/lib/schema-maintenance.php',
                'includes/lib/public-ajax-resource-guards.php',
                'includes/lib/entity-translations.php',
                'includes/lib/word-translations.php',
                'includes/pages/dictionary-page.php',
                'includes/pages/content-lesson-pages.php',
                'includes/pages/wordset-pages.php',
                'includes/lib/content-routes.php',
                'includes/shortcodes/dictionary-shortcode.php',
                'includes/i18n/language-switcher.php',
                'includes/shortcodes/language-switcher-shortcode.php',
                'docs/AI_CRAWLER_SUPPORT.md',
                'languages/TURKISH_TRANSLATION_GUIDELINES.md',
                'languages/ll-tools-text-domain-tr_TR.po',
                'languages/tier2-public-ui-sources.php',
                'scripts/check-public-i18n.php',
                'scripts/update-i18n.sh',
                'js/dictionary-*.js',
                'js/language-switcher.js',
                'css/dictionary-*.css',
                'css/language-switcher.css',
            ],
            'tests' => [
                'tests/Integration/AiCrawlerSupportTest.php',
                'tests/Integration/ContentRoutesTest.php',
                'tests/Integration/Dictionary*Test.php',
                'tests/Integration/DatabaseTransactionOwnershipTest.php',
                'tests/Integration/PublicAggregateWorkerTest.php',
                'tests/Integration/LocalePreferenceTest.php',
                'tests/Integration/PublicAjaxResourceGuardTest.php',
                'tests/Integration/PublicStaticCacheTest.php',
                'tests/Integration/PublicStaticCacheLifecycleTest.php',
                'tests/Integration/PublicUiTranslationManifestTest.php',
                'tests/e2e/specs/dictionary-*.spec.js',
                'tests/e2e/specs/maintenance-doc-contracts.spec.js',
            ],
        ],
        'offline-games-content-progress' => [
            'description' => 'Offline app export/sync, wordset games, user progress, content lessons, interlinear content, teacher classes, formative reporting, and LMS assignment/delivery connectors.',
            'load_when' => 'A change touches offline bundles, wordset games, progress/study rows, content lessons, teacher classes, quiz results, server-scored assignments, Google Classroom, or LMS integration.',
            'signals' => [
                'offline app',
                'speaking quota',
                'speaking score',
                'offline sync cooldown',
                'offline bundle missing script',
                'nested transaction',
                'savepoint probe',
                'index sync rollback',
                'offline export',
                'offline export lock',
                'step_pending',
                'prepare bundle',
                'APK preparation rollback',
                'offline sync',
                'offline session authentication',
                'll_tools_offline_sessions',
                'secret_hash',
                'legacy sessions',
                'wordset game',
                'frog pond',
                'lily pad',
                'dragon hatchery',
                'space shooter',
                'picture parts',
                'parts of a tree',
                'body parts',
                'staff preview',
                'clickable regions',
                'LLToolsPictureParts',
                'ZIPA',
                'Word Stack',
                'speaking games',
                'picture-parts',
                'user progress',
                'event payload byte limit',
                'mode_session_complete',
                'practice_first_try',
                'practice result query batch',
                'quiz result',
                'teacher gradebook',
                'server-scored assignment',
                'assignment attempt',
                'Google Classroom',
                'Google OAuth',
                'CourseWork API',
                'grade delivery worker',
                'LMS integration',
                'LTI 1.3',
                'Assignment and Grade Services',
                'AGS',
                'study metrics',
                'study request payload',
                'Unable to save right now',
                'learner settings save failure',
                'retained study-state draft',
                'stateSaveDraftRevision',
                'dotless i IPA migration',
                'content lesson',
                'content lesson index',
                'legacy lesson migration',
                'retained source lesson',
                'retained-source',
                'display_prereq_tree',
                'interlinear',
                'text document review note',
                'compare and set review note',
                'teacher class',
                'privacy retention',
                'game launch',
            ],
            'invariants' => [
                'Game launch and study candidate pools should be capped before hydration.',
                'Picture Parts resolves bounded bundled image views in source-image coordinates. Only wordset content staff receive its cards and scene payload. Viewport-sized play uses visual and audio cues while retaining localized accessible names. The Bingol Merkez pilot resolves exact published word and recording IDs and bypasses page caching.',
                'ZIPA is disabled until selected for a wordset. Stock uses the full upstream token table and no site rules. Browser and manager-hosted scoring use the same saved wordset profile and accept only visible, active cards.',
                'Offline export is an explicit bounded batch job. Acquire native flock before loading state, retain lock files outside deletable job directories, and make deletion contend with the same ownership; expired continuation cleanup retries after releasing its own handle.',
                'Offline export checkpoints use validated same-directory temporary-file replacement. Persist step_pending before append work; if its final checkpoint is missing, fail visibly and require a new export rather than replaying a possibly appended fragment. A retry after a successfully checkpointed completion returns the same result without writing again.',
                'Both export paths use one runtime asset inventory and shell writer; speaking-score.js must load before offline-app.js, and failed data, shell, manifest or README writes must fail export.',
                'Speaking Practice owns each pending microphone request; after close, a late getUserMedia result stops its tracks and cannot start recording.',
                'Transaction scopes join an existing transaction with savepoints; probe errors never justify START TRANSACTION, which could commit the caller\'s pending writes.',
                'Native bundle preparation validates and repairs a staged bundle before publishing bundle/config/state with rollback on publication errors. Reject overlapping source/workspace paths and nested directory symlinks or junctions; this rollback is not a crash-atomic transaction across all three destinations. Only named first-party builder entry points belong in this pack; native/vendor trees remain a separate review boundary.',
                'Offline sessions use one indexed InnoDB row per user/session key with hashed secrets, exact schema/index readiness, transactional eight-session eviction, and bounded cleanup.',
                'Session touch and revocation are fenced by the exact secret hash; legacy serialized-session import and revocation use bounded exact-snapshot CAS so concurrent or replacement sessions survive and conflicts fail closed.',
                'Progress views should prefer aggregate rows and bounded category lookups.',
                'Progress schema maintenance and recommendation planning live in user-progress-schema.php and user-study-recommendations.php; user-progress.php loads them at their original boundaries and retains AJAX, analytics, launch planning and shared user-meta CAS.',
                'Study-state settings writes serialize and only typed pre-write lock refusals retry automatically. Ambiguous failures retain local choices with localized Saving/Saved/error, explicit Retry, and dirty-navigation protection; fence acknowledgements when the draft changes, including before debounce, and mark only the latest acknowledged draft Saved.',
                'Progress/snapshot/goals/recommendation/analytics request collections must pass byte, count, and shape guards before JSON decoding, mapping, or query work; oversized batches are rejected rather than truncated.',
                'Individual progress-event payloads must pass the byte, node, and depth budget before sanitization or persistence; bounded legacy keys remain compatible.',
                'Client progress events require a stable caller-supplied UUID so retries cannot bypass ledger deduplication; only server-originated event creation may generate one.',
                'The one-time dotless-i recording_ipa correction is a leased WP-Cron keyset migration with durable cursor state and coalesced wordset-map rebuilds; public init only schedules it.',
                'Content-lesson completion autosaves through a nonce- and visibility-guarded request, mutates the bounded canonical user-meta list with compare-and-swap retries, and verifies the persisted boolean state before reporting success.',
                'Content-lesson indexes must stay scoped to one visible wordset, use exact retained category-ID rows, and fetch only one hard-capped page plus a continuation row; legacy prerequisite shims must not restore all-post scans.',
                'A retained-source legacy migration must keep one published empty shadow target for relationship/completion identity, canonicalize all target links and direct requests to the published source, and fail closed out of ordinary public catalogs; only the temporary display_prereq_tree compatibility index may opt a valid bridge into a compact source-linked card.',
                'Teacher-class admin surfaces must page classes, account options, and learner progress before hydration; assignment search must remain bounded.',
                'Teacher-class deletion publishes an exact-owner class lease before its roster barrier; membership writers take user then class locks and recheck the lease before committing either side.',
                'Membership mutations use fresh, error-checked reads for both initial arrays and verification under those locks. Query failure must roll back both sides and evict poisoned metadata caches before retry.',
                'Client-reported Practice results are formative: persist only the canonical bounded mode-session result contract, compute percentages server-side, and read only paged class learners in small payload-bounded query batches.',
                'Progress-report aggregate, ID, count, and user-query failures remain typed; teacher rows and summaries render unavailable rather than converting incomplete reads to zero.',
                'Text-document review-note autosave is one-in-flight/latest-queued and the shared meta array is updated with exact-value CAS; stale same-key bases return a visible conflict rather than overwriting.',
                'LMS grade passback requires server-verifiable assignments and attempts plus a durable after-commit outbox; never perform outbound delivery in the learner-progress transaction.',
                'Published assignment revisions are immutable, answer correctness is derived from the frozen server manifest, and the client never supplies a score or correctness flag.',
                'External grade delivery is revision-pinned, deduplicated, lease-owned, stale-grade suppressed, bounded to twenty rows, and scheduled only after the owning authoritative grade transaction commits; repair and throttled runtime recovery re-arm stranded rows.',
                'Direct external-identity and recipient writers join the assignment transaction, lock the learner row, current-read both privacy fences, and re-read authoritative mappings before mutation.',
                'Google OAuth refresh credentials use authenticated configuration-key encryption; Google origins are fixed, OAuth state/PKCE are one-use with bounded scheduled retention, and Classroom writes remain disabled until an exact provider adapter and authoritative grade mappings pass sandbox tests.',
                'Account deletion uses atomic per-user tombstones through the post-delete hook, fences late LMS writes, removes local rows without provider callbacks, and keyset-resumes bounded overflow; privacy storage failures return explicit errors.',
                'Deleted-account cleanup can complete without local erasure only after fresh bounded absence verification under its retained tombstone and advisory lock. Actual local deletion remains transactional; durable engine blockers carry bounded details and backed-off due times honored by workers/resumers. Administrator-only Site Health samples at most fifty jobs without exposing account identities.',
                'Privacy erasure preserves externally owned simplefavorites data but records an LL-owned marker that prevents its legacy lesson completions from being replayed.',
                'A Google grade write must bind the authoritative local learner to both the expected Google user ID and exact submission before PATCH and verify the same identity in the response.',
            ],
            'sources' => [
                'includes/offline-app-sync.php',
                'includes/admin/offline-app-export.php',
                'includes/pages/wordset-pages.php',
                'includes/lib/content-routes.php',
                'js/wordset-offline-export.js',
                'offline-app/offline-app.js',
                'offline-app/speaking-score.js',
                'templates/offline-app-shell-template.php',
                'offline-app-builder/README.md',
                'offline-app-builder/scripts/prepare-bundle.mjs',
                'offline-app-builder/scripts/build-apk.mjs',
                'offline-app-builder/scripts/apply-app-icon.mjs',
                'offline-app-builder/scripts/inject-stt-bundle.mjs',
                'offline-app-builder/scripts/input-path.mjs',
                'includes/pages/wordset-games.php',
                'includes/pages/listening-game*.php',
                'js/listening-*.js',
                'css/listening-games.css',
                'tests/e2e/specs/listening-games.spec.js',
                'tests/e2e/specs/flight-learning.spec.js',
                'tests/Integration/ListeningGamesTest.php',
                'includes/pages/wordset-game-demos.php',
                'includes/lib/wordset-game-progress.php',
                'includes/lib/wordset-level-daily.php',
                'includes/lib/wordset-level-game.php',
                'includes/pages/wordset-zipa-games.php',
                'includes/admin/zipa-settings.php',
                'includes/lib/zipa-*.php',
                'js/zipa/zipa-*',
                'docs/ZIPA_SPEAKING_GAMES.md',
                'includes/lib/mutation-job-state.php',
                'js/wordset-games.js',
                'js/space-shooter-flight.js',
                'js/game-learning.js',
                'includes/pages/game-learning.php',
                'tests/Integration/GameLearningTest.php',
                'tests/e2e/specs/game-learning.spec.js',
                'js/wordset-games-page.js',
                'js/frog-pond*.js',
                'js/dragon-hatchery*.js',
                'css/frog-pond.css',
                'css/dragon-hatchery.css',
                'css/wordset-games.css',
                'includes/pages/picture-parts*.php',
                'js/picture-parts.js',
                'css/picture-parts.css',
                'includes/user-progress*.php',
                'includes/user-study-recommendations.php',
                'includes/lib/database-transactions.php',
                'includes/user-study.php',
                'includes/privacy.php',
                'includes/admin/privacy-cleanup-health.php',
                'js/wordset-pages.js',
                'css/wordset-pages.css',
                'includes/content-lesson-progress.php',
                'includes/content-lesson-cloze.php',
                'docs/LESSON_ACTIVITIES.md',
                'js/content-lesson-cloze*.js',
                'css/content-lesson-cloze.css',
                'includes/legacy-content-lesson-contracts.php',
                'includes/migrations/legacy-content-lessons.php',
                'docs/LEGACY_LESSON_MIGRATION_RUNBOOK.md',
                'includes/post-types/content-lesson-post-type.php',
                'includes/pages/content-lesson-pages.php',
                'includes/shortcodes/content-lesson-index-shortcode.php',
                'templates/content-lesson-template.php',
                'js/content-lesson-admin.js',
                'js/content-lesson-progress.js',
                'css/content-lesson-pages.css',
                'css/content-lesson-index.css',
                'includes/lib/interlinear.php',
                'includes/teacher-classes.php',
                'includes/admin/teacher-classes-page.php',
                'js/flashcard-widget/results.js',
                'js/flashcard-widget/progress-tracker.js',
                'includes/lms/credential-store.php',
                'includes/lms/assignments.php',
                'includes/lms/grade-delivery.php',
                'includes/lms/google-classroom.php',
                'includes/lms/lti.php',
                'includes/lms/lti-accounts.php',
                'includes/lms/assignment-experience.php',
                'includes/admin/lti-integration.php',
                'js/assignment-player.js',
                'css/assignment-player.css',
                'templates/assignment-player.php',
                'css/lti-accounts.css',
                'includes/admin/google-classroom-integration.php',
                'includes/api/lms-rest.php',
                'docs/LMS_INTEGRATION_PLAN.md',
                'docs/GOOGLE_CLASSROOM_SETUP.md',
                'docs/MOODLE_SETUP.md',
            ],
            'tests' => [
                'tests/Integration/OfflineApp*Test.php',
                'tests/Integration/ContentRoutesTest.php',
                'tests/Integration/WordsetGames*Test.php',
                'tests/Integration/Zipa*Test.php',
                'tests/Integration/UserProgress*Test.php',
                'tests/Integration/DatabaseTransactionOwnershipTest.php',
                'tests/Integration/UserStateResourceGuardTest.php',
                'tests/Integration/WordGridIpaLanguageCasingTest.php',
                'tests/Integration/ContentLesson*Test.php',
                'tests/Integration/LegacyContentLessonMigrationTest.php',
                'tests/Integration/TeacherClassesTest.php',
                'tests/Integration/UserProgressPracticeResultTest.php',
                'tests/Integration/InternalReviewNotesTest.php',
                'tests/Integration/Lms*Test.php',
                'tests/Integration/PrivacyCleanupHealthTest.php',
                'tests/Integration/GoogleClassroom*Test.php',
                'tests/Integration/Lti*Test.php',
                'tests/e2e/specs/lti-*.spec.js',
                'tests/e2e/specs/lms-assignment-*.spec.js',
                'tests/e2e/specs/practice-option-constraints.spec.js',
                'tests/e2e/specs/offline-*.spec.js',
                'tests/e2e/specs/prompt-card-progress-tracker.spec.js',
                'tests/e2e/helpers/owned-fixture-file.js',
                'tests/e2e/helpers/request-guard.js',
                'tests/e2e/fixtures/request-guard-mu.php',
                'tests/e2e/specs/fixture-file-ownership.spec.js',
                'tests/e2e/fixtures/seed-flashcard-widget-start.php',
                'tests/e2e/specs/wordset-offline-export-job-progress.spec.js',
                'tests/e2e/specs/wordset-study-save-recovery.spec.js',
                'offline-app-builder/tests/builder-hardening.test.mjs',
                'offline-app-builder/tests/release-workspace.test.mjs',
                'offline-app-builder/tests/app-icon-reset.test.mjs',
                'offline-app-builder/tests/inject-stt-transaction.test.mjs',
                'offline-app-builder/tests/input-path.test.mjs',
                'tests/e2e/specs/wordset-games-space-shooter.spec.js',
                'tests/e2e/specs/wordset-pages-listening-launch.spec.js',
                'tests/e2e/specs/offline-app-shell-launcher.spec.js',
                'tests/e2e/specs/wordset-hero-mobile-games-chip.spec.js',
                'tests/e2e/specs/frog-pond.spec.js',
                'tests/e2e/specs/dragon-*.spec.js',
                'tests/e2e/specs/private-game-demos.spec.js',
                'tests/e2e/specs/picture-parts.spec.js',
                'tests/e2e/fixtures/picture-parts-games-shell.php',
                'tests/e2e/specs/content-lesson-*.spec.js',
                'tests/e2e/specs/text-document-review-notes-autosave.spec.js',
                'tests/e2e/specs/teacher-classes-frontend.spec.js',
                'tests/e2e/helpers/teacher-fixture-cleanup.js',
                'tests/e2e/fixtures/seed-teacher-classes.php',
                'tests/e2e/fixtures/teacher-fixture-mock.php',
                'tests/e2e/specs/teacher-fixture-cleanup.spec.js',
            ],
        ],
        'performance-benchmark' => [
            'description' => 'Performance fixture manifests, seeding, Playwright scenarios, budgets, history comparison, and bounded cache maintenance.',
            'load_when' => 'A change touches performance test data, benchmark scenarios, page-speed budgets, release-to-release performance evidence, or expired LL-owned transient cleanup.',
            'signals' => [
                'performance',
                'benchmark',
                'page speed',
                'large wordset',
                'XL profile',
                'Genç profile',
                'stress-2x profile',
                'fixture seeding',
                'LL_PERF_SKIP_SEED',
                'canonical-json-v1',
                'LL_E2E_PERF_CONFIG_LOCKED',
                'verify-performance-manifest',
                'stored fixture JSON',
                'query count',
                'payload size',
                'first actionable',
                'throttled load',
                'history comparison',
                'regression budget',
                'expired transient',
                'wp_options cleanup',
                'external object cache',
                'wordset buttons',
                'anonymous lesson count',
                'resumable aggregate',
                'prompt-card cursor',
                'manual category order',
                'vocab lesson timestamp aggregate',
            ],
            'invariants' => [
                'Default benchmark runs must stay affordable.',
                'Use the nearest large profile: genc for the 209-category production-shaped settings/recorder workload, xl for generic 3000-word coverage, and stress-2x for 5000 words.',
                'Recorder-enabled manifests require admin credentials, three initially actionable categories, exact final category coverage, and bounded default six-category request counts.',
                'History comparisons must only compare compatible fixture shapes and throttle profiles.',
                'Recorder media-blocked diagnostics have separate report identity and never compare or append history; preserve normal timeout budgets and distinguish response waiting from PHP-only cost.',
                'Use the tagged Genç recorder profiler for bounded cold/warm PHP measurements and exact-key reset; paired browser diagnostics require matching recorder, locale, source scope, and initial cache state. Fixture media changes need a new fixture identity, not a claimed production speedup.',
                'Named profiles own one manifest/history/report tuple; skip-seed verifies the stored canonical fixture contract read-only, passes the small stored JSON as an explicit verifier argument across WSL/Windows PHP boundaries, and run-e2e preserves every locked parent LL_E2E_PERF_* value across env loading.',
                'Expired transient maintenance stays exact-prefix allowlisted, cron-only, database-only and renewed-timeout protected. Prune only literal-covered prefix scans; indexed per-prefix oldest-first sets use SQL UNION before the global expiry/option-ID cap of 200 and value join. The runtime budget is a soft deadline between attempts: slow selection still permits one guarded deletion attempt, with no hard wall-clock claim.',
                'Cold public wordset-button renders must remain request-bounded across lesson pairs, prompt cards, and raw words; only a generation- and lock-fenced complete aggregate may replace last-known-good output.',
                'Cold signed-in navigation may show currently authorized private hydrating cards without a public manifest; manifest_found remains false and incomplete visibility fails closed. This does not permit provisional counts or extra word/audio scans.',
                'Manual category ordering skips lesson reads for complete saved orders and queries only missing categories in 200-ID aggregate batches without priming lesson posts or metadata.',
            ],
            'sources' => [
                'docs/PERFORMANCE_ARCHITECTURE.md',
                'includes/lib/expired-transient-maintenance.php',
                'includes/shortcodes/wordset-buttons-shortcode.php',
                'includes/taxonomies/word-category-taxonomy.php',
                'includes/taxonomies/wordset-taxonomy.php',
                'includes/lib/wordset-grammar.php',
                'includes/lib/mutation-job-state.php',
                'tests/performance/README.md',
                'tests/performance/fixtures/performance-wordsets*.json',
                'tests/performance/lib/performance-manifest.php',
                'tests/performance/seed-performance-fixtures.php',
                'tests/performance/profile-recorder-summary.php',
                'tests/performance/verify-performance-manifest.php',
                'tests/bin/run-performance-benchmark.sh',
                'tests/bin/run-e2e.sh',
                'scripts/summarize-performance-history.js',
                'tests/e2e/specs/performance-benchmark.spec.js',
                'tests/e2e/specs/performance-benchmark-contracts.spec.js',
                'tests/e2e/helpers/performance-benchmark.js',
                'tests/e2e/helpers/recorder-http-phases.js',
                'tests/e2e/specs/page-speed-throttled-load.spec.js',
                'tests/e2e/specs/wordset-page-speed-large-wordset.spec.js',
                'tests/Integration/ExpiredTransientMaintenanceTest.php',
                'tests/Integration/WordsetButtonsShortcodeTest.php',
                'tests/Integration/WordsetManualOrderingResourceTest.php',
            ],
            'tests' => [
                'tests/e2e/specs/performance-benchmark.spec.js',
                'tests/e2e/specs/performance-benchmark-contracts.spec.js',
                'tests/e2e/specs/recorder-http-phases.spec.js',
                'tests/e2e/specs/page-speed-throttled-load.spec.js',
                'tests/e2e/specs/wordset-page-speed-large-wordset.spec.js',
                'tests/Integration/ExpiredTransientMaintenanceTest.php',
                'tests/Integration/WordsetButtonsShortcodeTest.php',
                'tests/Integration/WordsetManualOrderingResourceTest.php',
            ],
        ],
    ];
}

function ll_tools_context_pack_print_usage(): void
{
    echo "Usage:\n";
    echo "  php scripts/build-ai-context-pack.php --list\n";
    echo "  php scripts/build-ai-context-pack.php --suggest-pack \"task description\"\n";
    echo "  php scripts/build-ai-context-pack.php --activity-report [--output <path|->] [--format markdown|json|both]\n";
    echo "  php scripts/build-ai-context-pack.php --pack <name> [--output <path|->] [--format markdown|json|both]\n";
    echo "  php scripts/build-ai-context-pack.php --all [--output <directory>] [--format markdown|json|both] [--check]\n";
    echo "Options:\n";
    echo "  --max-chars <n>       Total markdown character budget, default 120000, 0 for uncapped.\n";
    echo "  --max-file-chars <n>  Per-file excerpt budget, default 12000.\n";
    echo "  --excerpt-lines <n>   Max lines per file excerpt window, default 80.\n";
    echo "  --history-months <n>  Git history window for change-frequency hints, default 12, 0 to disable.\n";
    echo "  --max-change-files <n> Max hot/quiet file rows in the frequency summary, default 12.\n";
    echo "  --manifest-only       Write indexes and metadata without source excerpts.\n";
    echo "  --changed-only        Include only tracked files changed from HEAD.\n";
    echo "  --include-untracked   Include untracked files with --changed-only.\n";
    echo "  --check               Exit non-zero when configured source patterns are missing.\n";
}

function ll_tools_context_pack_base_source_patterns(): array
{
    return [
        'AGENTS.md',
        'CODEBASE_ARCHITECTURE.md',
        'docs/PERFORMANCE_ARCHITECTURE.md',
        'docs/ai-context/*.md',
        'tests/AI_TESTING_PLAYBOOK.md',
        'tests/README.md',
    ];
}

function ll_tools_context_pack_build(string $root, string $packName, array $pack, array $settings): array
{
    $sourcePatterns = array_merge(ll_tools_context_pack_base_source_patterns(), $pack['sources']);
    $testPatterns = $pack['tests'];
    $expandedSources = ll_tools_context_pack_expand_patterns($root, $sourcePatterns);
    $expandedTests = ll_tools_context_pack_expand_patterns($root, $testPatterns);
    $files = array_values(array_unique(array_merge($expandedSources['files'], $expandedTests['files'])));
    $changedFiles = [];
    if ($settings['changed_only']) {
        $changedFiles = ll_tools_context_pack_changed_files($root, $settings['include_untracked']);
        $changedLookup = array_fill_keys($changedFiles, true);
        $files = array_values(array_filter($files, static function (string $file) use ($changedLookup): bool {
            return isset($changedLookup[$file]);
        }));
    }

    $changeStats = ll_tools_context_pack_change_frequency($root, $settings['history_months']);
    $sourceRows = [];
    foreach ($files as $file) {
        $absolute = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file);
        $contents = is_file($absolute) ? (string) file_get_contents($absolute) : '';
        $recentChanges = (int) ($changeStats['counts'][$file] ?? 0);
        $sourceRows[] = [
            'path' => $file,
            'bytes' => strlen($contents),
            'lines' => $contents === '' ? 0 : substr_count($contents, "\n") + 1,
            'sha256' => is_file($absolute) ? hash_file('sha256', $absolute) : '',
            'recent_changes' => $recentChanges,
            'change_rank' => $changeStats['ranks'][$file] ?? null,
            'change_band' => $changeStats['bands'][$file] ?? ($recentChanges > 0 ? 'cool' : 'quiet'),
            'anchors' => ll_tools_context_pack_extract_anchors($file, $contents),
        ];
    }

    $missing = array_values(array_unique(array_merge($expandedSources['missing'], $expandedTests['missing'])));
    $metadata = [
        'schema' => 'll-tools-ai-context-pack/v1',
        'pack_id' => $packName,
        'generated_at_gmt' => gmdate('c'),
        'git_head' => ll_tools_context_pack_git($root, ['rev-parse', '--short', 'HEAD']),
        'worktree_status' => ll_tools_context_pack_git($root, ['status', '--short']) === '' ? 'clean' : 'dirty',
        'max_chars' => $settings['max_chars'],
        'max_file_chars' => $settings['max_file_chars'],
        'history_months' => $settings['history_months'],
        'change_frequency_counted_files' => count($changeStats['counts']),
        'changed_only' => $settings['changed_only'] ? 'true' : 'false',
        'include_untracked' => $settings['include_untracked'] ? 'true' : 'false',
        'changed_source_count' => count($changedFiles),
        'source_count' => count($sourceRows),
        'missing_patterns' => $missing,
    ];

    $markdown = ll_tools_context_pack_render_markdown($root, $packName, $pack, $metadata, $sourceRows, $missing, $settings);

    return [
        'metadata' => $metadata,
        'pack' => [
            'description' => $pack['description'],
            'load_when' => $pack['load_when'],
            'signals' => $pack['signals'] ?? [],
            'invariants' => $pack['invariants'],
        ],
        'sources' => $sourceRows,
        'missing' => $missing,
        'markdown' => $markdown,
    ];
}

function ll_tools_context_pack_suggest_packs(array $packs, array $aliases, string $query, array $settings): array
{
    $normalizedQuery = ll_tools_context_pack_normalize_text($query);
    $queryTokens = ll_tools_context_pack_tokenize($query);
    $rows = [];

    foreach ($packs as $packName => $pack) {
        $signals = $pack['signals'] ?? [];
        $haystack = ll_tools_context_pack_normalize_text(implode(' ', array_merge([
            $packName,
            $pack['description'],
            $pack['load_when'],
        ], $signals, $pack['invariants'])));

        $score = 0;
        $matches = [];
        foreach ($signals as $signal) {
            $normalizedSignal = ll_tools_context_pack_normalize_text($signal);
            if ($normalizedSignal !== '' && strpos($normalizedQuery, $normalizedSignal) !== false) {
                $score += strpos($normalizedSignal, ' ') === false ? 4 : 8;
                $matches[] = $signal;
                continue;
            }

            $signalTokens = ll_tools_context_pack_tokenize($signal);
            $overlap = array_intersect($queryTokens, $signalTokens);
            if ($overlap) {
                $score += count($overlap) * 2;
                $matches[] = $signal;
            }
        }

        foreach ($queryTokens as $token) {
            if (strlen($token) < 4) {
                continue;
            }
            if (strpos($haystack, $token) !== false) {
                $score++;
            }
        }

        $matches = array_values(array_unique($matches));
        $rows[] = [
            'pack_id' => $packName,
            'score' => $score,
            'description' => $pack['description'],
            'load_when' => $pack['load_when'],
            'matched_signals' => array_slice($matches, 0, 8),
            'aliases' => array_keys(array_filter($aliases, static function (string $target) use ($packName): bool {
                return $target === $packName;
            })),
        ];
    }

    usort($rows, static function (array $a, array $b): int {
        $scoreCompare = (int) $b['score'] <=> (int) $a['score'];
        if ($scoreCompare !== 0) {
            return $scoreCompare;
        }
        return strcmp($a['pack_id'], $b['pack_id']);
    });

    $matchedRows = array_values(array_filter($rows, static function (array $row): bool {
        return !empty($row['matched_signals']);
    }));
    if ($matchedRows) {
        $rows = $matchedRows;
    }

    $positiveRows = array_values(array_filter($rows, static function (array $row): bool {
        return (int) $row['score'] > 0;
    }));
    if ($positiveRows) {
        $rows = $positiveRows;
    }

    $rows = array_slice($rows, 0, 5);
    $metadata = [
        'schema' => 'll-tools-ai-pack-suggestion/v1',
        'generated_at_gmt' => gmdate('c'),
        'query' => $query,
        'history_months' => $settings['history_months'],
    ];

    return [
        'metadata' => $metadata,
        'suggestions' => $rows,
        'markdown' => ll_tools_context_pack_render_suggestions_markdown($metadata, $rows),
    ];
}

function ll_tools_context_pack_activity_report(string $root, array $packs, array $settings): array
{
    $historyMonths = (int) $settings['history_months'];
    $changeStats = ll_tools_context_pack_change_frequency($root, $historyMonths);
    $files = ll_tools_context_pack_all_files($root);
    $packFiles = [];
    $filePacks = [];

    foreach ($packs as $packName => $pack) {
        $patterns = array_merge(ll_tools_context_pack_base_source_patterns(), $pack['sources'], $pack['tests']);
        $expanded = ll_tools_context_pack_expand_patterns($root, $patterns);
        $packFiles[$packName] = $expanded['files'];
        foreach ($expanded['files'] as $file) {
            $filePacks[$file][] = $packName;
        }
    }

    $rows = [];
    $directorySummary = [];
    $changedCurrentFiles = 0;
    foreach ($files as $file) {
        $absolute = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file);
        $bytes = is_file($absolute) ? (int) filesize($absolute) : 0;
        $recentChanges = (int) ($changeStats['counts'][$file] ?? 0);
        $topLevel = ll_tools_context_pack_top_level($file);
        $band = $changeStats['bands'][$file] ?? ($recentChanges > 0 ? 'cool' : 'quiet');
        $row = [
            'path' => $file,
            'top_level' => $topLevel,
            'bytes' => $bytes,
            'recent_changes' => $recentChanges,
            'change_rank' => $changeStats['ranks'][$file] ?? null,
            'change_band' => $band,
            'packs' => $filePacks[$file] ?? [],
        ];
        $rows[] = $row;

        if (!isset($directorySummary[$topLevel])) {
            $directorySummary[$topLevel] = [
                'top_level' => $topLevel,
                'file_count' => 0,
                'bytes' => 0,
                'changed_files' => 0,
                'quiet_files' => 0,
                'hot_files' => 0,
            ];
        }
        $directorySummary[$topLevel]['file_count']++;
        $directorySummary[$topLevel]['bytes'] += $bytes;
        if ($recentChanges > 0) {
            $directorySummary[$topLevel]['changed_files']++;
            $changedCurrentFiles++;
        } else {
            $directorySummary[$topLevel]['quiet_files']++;
        }
        if ($band === 'hot') {
            $directorySummary[$topLevel]['hot_files']++;
        }
    }

    usort($rows, static function (array $a, array $b): int {
        $changeCompare = (int) $b['recent_changes'] <=> (int) $a['recent_changes'];
        if ($changeCompare !== 0) {
            return $changeCompare;
        }
        return strcmp($a['path'], $b['path']);
    });

    $quietRows = array_values(array_filter($rows, static function (array $row): bool {
        return (int) $row['recent_changes'] === 0;
    }));
    usort($quietRows, static function (array $a, array $b): int {
        $bytesCompare = (int) $b['bytes'] <=> (int) $a['bytes'];
        if ($bytesCompare !== 0) {
            return $bytesCompare;
        }
        return strcmp($a['path'], $b['path']);
    });

    $directoryRows = array_values($directorySummary);
    usort($directoryRows, static function (array $a, array $b): int {
        $hotCompare = (int) $b['hot_files'] <=> (int) $a['hot_files'];
        if ($hotCompare !== 0) {
            return $hotCompare;
        }
        return (int) $b['changed_files'] <=> (int) $a['changed_files'];
    });

    $packRows = [];
    foreach ($packFiles as $packName => $filesInPack) {
        $packRows[] = ll_tools_context_pack_activity_pack_row($packName, $filesInPack, $changeStats);
    }

    $metadata = [
        'schema' => 'll-tools-ai-file-activity-report/v1',
        'generated_at_gmt' => gmdate('c'),
        'git_head' => ll_tools_context_pack_git($root, ['rev-parse', '--short', 'HEAD']),
        'history_months' => $historyMonths,
        'source_file_count' => count($files),
        'changed_file_count' => $changedCurrentFiles,
        'excluded_prefixes' => ll_tools_context_pack_excluded_prefixes(),
    ];

    $rowLimit = max(0, (int) $settings['max_change_files']);
    $payload = [
        'metadata' => $metadata,
        'directories' => $directoryRows,
        'packs' => $packRows,
        'most_changed_files' => array_slice($rows, 0, $rowLimit),
        'quiet_large_files' => array_slice($quietRows, 0, $rowLimit),
    ];

    return [
        'metadata' => $metadata,
        'payload' => $payload,
        'markdown' => ll_tools_context_pack_render_activity_markdown($payload),
    ];
}

function ll_tools_context_pack_render_suggestions_markdown(array $metadata, array $rows): string
{
    $markdown = '# LL Tools Context Pack Suggestions' . "\n\n";
    $markdown .= 'Query: `' . str_replace('`', "'", (string) $metadata['query']) . "`\n\n";
    $markdown .= "| Rank | Pack | Score | Matched Signals | Next Command |\n";
    $markdown .= "| ---: | --- | ---: | --- | --- |\n";
    foreach ($rows as $index => $row) {
        $matched = $row['matched_signals'] ? implode(', ', $row['matched_signals']) : '_none_';
        $command = 'php scripts/build-ai-context-pack.php --pack ' . $row['pack_id'] . ' --manifest-only';
        $markdown .= '| ' . ($index + 1) . ' | `' . $row['pack_id'] . '` | ' . (int) $row['score'] . ' | '
            . ll_tools_context_pack_table_cell($matched) . ' | `' . $command . "` |\n";
    }

    $markdown .= "\nUse this as a starting point only. Verify ownership with source search and focused tests before editing.\n";
    return $markdown;
}

function ll_tools_context_pack_activity_pack_row(string $packName, array $filesInPack, array $changeStats): array
{
    $changed = 0;
    $quiet = 0;
    $hot = 0;
    $topFiles = [];

    foreach ($filesInPack as $file) {
        $recentChanges = (int) ($changeStats['counts'][$file] ?? 0);
        $band = $changeStats['bands'][$file] ?? ($recentChanges > 0 ? 'cool' : 'quiet');
        if ($recentChanges > 0) {
            $changed++;
        } else {
            $quiet++;
        }
        if ($band === 'hot') {
            $hot++;
        }
        if ($recentChanges > 0) {
            $topFiles[] = [
                'path' => $file,
                'recent_changes' => $recentChanges,
                'change_rank' => $changeStats['ranks'][$file] ?? null,
                'change_band' => $band,
            ];
        }
    }

    usort($topFiles, static function (array $a, array $b): int {
        $changeCompare = (int) $b['recent_changes'] <=> (int) $a['recent_changes'];
        if ($changeCompare !== 0) {
            return $changeCompare;
        }
        return strcmp($a['path'], $b['path']);
    });

    return [
        'pack_id' => $packName,
        'file_count' => count($filesInPack),
        'changed_files' => $changed,
        'quiet_files' => $quiet,
        'hot_files' => $hot,
        'top_files' => array_slice($topFiles, 0, 8),
    ];
}

function ll_tools_context_pack_render_activity_markdown(array $payload): string
{
    $metadata = $payload['metadata'];
    $markdown = '# LL Tools File Activity Report' . "\n\n";
    $markdown .= '- Git HEAD: `' . $metadata['git_head'] . "`\n";
    $markdown .= '- History window: last ' . (int) $metadata['history_months'] . " months\n";
    $markdown .= '- Source files counted after AI context exclusions: ' . (int) $metadata['source_file_count'] . "\n";
    $markdown .= '- Files with at least one recent change: ' . (int) $metadata['changed_file_count'] . "\n\n";
    $markdown .= "Use this report as a scan-order hint. Quiet files can still be authoritative owner files.\n\n";

    $markdown .= "## Directory Signals\n\n";
    $markdown .= "| Directory | Files | Changed | Quiet | Hot |\n";
    $markdown .= "| --- | ---: | ---: | ---: | ---: |\n";
    foreach ($payload['directories'] as $row) {
        $markdown .= '| `' . $row['top_level'] . '` | ' . (int) $row['file_count'] . ' | '
            . (int) $row['changed_files'] . ' | ' . (int) $row['quiet_files'] . ' | '
            . (int) $row['hot_files'] . " |\n";
    }

    $markdown .= "\n## Pack Signals\n\n";
    $markdown .= "| Pack | Files | Changed | Quiet | Hot | Most Changed Files |\n";
    $markdown .= "| --- | ---: | ---: | ---: | ---: | --- |\n";
    foreach ($payload['packs'] as $row) {
        $topFiles = array_map(static function (array $file): string {
            return '`' . $file['path'] . '` (' . (int) $file['recent_changes'] . ')';
        }, array_slice($row['top_files'], 0, 5));
        $markdown .= '| `' . $row['pack_id'] . '` | ' . (int) $row['file_count'] . ' | '
            . (int) $row['changed_files'] . ' | ' . (int) $row['quiet_files'] . ' | '
            . (int) $row['hot_files'] . ' | ' . ll_tools_context_pack_table_cell(implode(', ', $topFiles)) . " |\n";
    }

    $markdown .= "\n## Most Changed Files\n\n";
    foreach ($payload['most_changed_files'] as $row) {
        $packs = $row['packs'] ? implode(', ', $row['packs']) : 'no pack';
        $markdown .= '- `' . $row['path'] . '`: ' . ll_tools_context_pack_change_signal($row)
            . '; packs: ' . $packs . "\n";
    }

    $markdown .= "\n## Largest Quiet Files\n\n";
    foreach ($payload['quiet_large_files'] as $row) {
        $packs = $row['packs'] ? implode(', ', $row['packs']) : 'no pack';
        $markdown .= '- `' . $row['path'] . '`: ' . number_format((int) $row['bytes']) . ' bytes; packs: ' . $packs . "\n";
    }

    return $markdown;
}

function ll_tools_context_pack_normalize_text(string $text): string
{
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9]+/', ' ', $text);
    return trim((string) $text);
}

function ll_tools_context_pack_tokenize(string $text): array
{
    $normalized = ll_tools_context_pack_normalize_text($text);
    if ($normalized === '') {
        return [];
    }

    $stopWords = array_fill_keys([
        'about',
        'after',
        'again',
        'with',
        'from',
        'that',
        'this',
        'when',
        'where',
        'which',
        'into',
        'the',
        'and',
        'for',
        'but',
        'fix',
        'bug',
        'change',
        'update',
        'page',
    ], true);

    $tokens = [];
    foreach (preg_split('/\s+/', $normalized) as $token) {
        if ($token === '' || isset($stopWords[$token])) {
            continue;
        }
        $tokens[] = $token;
    }

    return array_values(array_unique($tokens));
}

function ll_tools_context_pack_top_level(string $path): string
{
    if (strpos($path, '/') === false) {
        return '<root>';
    }

    return substr($path, 0, strpos($path, '/'));
}

function ll_tools_context_pack_expand_patterns(string $root, array $patterns): array
{
    $allFiles = null;
    $files = [];
    $missing = [];

    foreach ($patterns as $pattern) {
        $pattern = str_replace('\\', '/', (string) $pattern);
        if (!ll_tools_context_pack_has_glob($pattern)) {
            if (is_file($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pattern))) {
                $files[] = $pattern;
            } else {
                $missing[] = $pattern;
            }
            continue;
        }

        if ($allFiles === null) {
            $allFiles = ll_tools_context_pack_all_files($root);
        }

        $regex = ll_tools_context_pack_pattern_regex($pattern);
        $matches = array_values(array_filter($allFiles, static function (string $file) use ($regex): bool {
            return preg_match($regex, $file) === 1;
        }));

        if ($matches) {
            array_push($files, ...$matches);
        } else {
            $missing[] = $pattern;
        }
    }

    sort($files);
    sort($missing);

    return [
        'files' => array_values(array_unique($files)),
        'missing' => array_values(array_unique($missing)),
    ];
}

function ll_tools_context_pack_changed_files(string $root, bool $includeUntracked): array
{
    $outputs = [
        ll_tools_context_pack_git($root, ['diff', '--name-only', '--diff-filter=ACMRTUXB', 'HEAD', '--']),
        ll_tools_context_pack_git($root, ['diff', '--cached', '--name-only', '--diff-filter=ACMRTUXB', '--']),
    ];
    if ($includeUntracked) {
        $outputs[] = ll_tools_context_pack_git($root, ['ls-files', '--others', '--exclude-standard']);
    }

    $files = [];
    foreach ($outputs as $output) {
        foreach (preg_split('/\r\n|\r|\n/', trim((string) $output)) as $file) {
            $file = str_replace('\\', '/', trim($file));
            if ($file === '' || ll_tools_context_pack_is_excluded($file)) {
                continue;
            }
            $files[] = $file;
        }
    }

    $files = array_values(array_unique($files));
    sort($files);
    return $files;
}

function ll_tools_context_pack_change_frequency(string $root, int $historyMonths): array
{
    static $cache = [];

    if ($historyMonths <= 0) {
        return [
            'counts' => [],
            'ranks' => [],
            'bands' => [],
        ];
    }

    $cacheKey = $root . '|' . $historyMonths;
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $output = ll_tools_context_pack_git($root, [
        'log',
        '--since=' . $historyMonths . ' months ago',
        '--name-only',
        '--pretty=format:',
        '--',
        '.',
    ]);

    $counts = [];
    foreach (preg_split('/\r\n|\r|\n/', trim((string) $output)) as $file) {
        $file = str_replace('\\', '/', trim($file));
        if ($file === '' || ll_tools_context_pack_is_excluded($file)) {
            continue;
        }
        $counts[$file] = ($counts[$file] ?? 0) + 1;
    }

    arsort($counts);
    $rankedFiles = array_keys($counts);
    $rankCount = count($rankedFiles);
    $hotLimit = $rankCount > 0 ? max(20, (int) ceil($rankCount * 0.05)) : 0;
    $warmLimit = $rankCount > 0 ? max(80, (int) ceil($rankCount * 0.20)) : 0;

    $ranks = [];
    $bands = [];
    foreach ($rankedFiles as $index => $file) {
        $rank = $index + 1;
        $ranks[$file] = $rank;
        if ($rank <= $hotLimit) {
            $bands[$file] = 'hot';
        } elseif ($rank <= $warmLimit) {
            $bands[$file] = 'warm';
        } else {
            $bands[$file] = 'cool';
        }
    }

    $cache[$cacheKey] = [
        'counts' => $counts,
        'ranks' => $ranks,
        'bands' => $bands,
    ];

    return $cache[$cacheKey];
}

function ll_tools_context_pack_has_glob(string $pattern): bool
{
    return strpbrk($pattern, '*?[') !== false;
}

function ll_tools_context_pack_all_files(string $root): array
{
    static $cache = [];

    if (isset($cache[$root])) {
        return $cache[$root];
    }

    $gitFiles = ll_tools_context_pack_git($root, ['ls-files', '--cached', '--others', '--exclude-standard']);
    $files = [];
    foreach (preg_split('/\r\n|\r|\n/', trim((string) $gitFiles)) as $file) {
        $file = str_replace('\\', '/', trim($file));
        if ($file === '' || ll_tools_context_pack_is_excluded($file)) {
            continue;
        }
        $files[] = $file;
    }

    if ($files) {
        $files = array_values(array_unique($files));
        sort($files);
        $cache[$root] = $files;
        return $cache[$root];
    }

    $files = [];
    $directory = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
    $filter = new RecursiveCallbackFilterIterator(
        $directory,
        static function (SplFileInfo $current) use ($root): bool {
            if (!$current->isDir()) {
                return true;
            }

            $relative = str_replace('\\', '/', substr($current->getPathname(), strlen($root) + 1));
            return !ll_tools_context_pack_is_excluded_directory($relative);
        }
    );
    $iterator = new RecursiveIteratorIterator($filter);
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo instanceof SplFileInfo || !$fileInfo->isFile()) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($fileInfo->getPathname(), strlen($root) + 1));
        if (ll_tools_context_pack_is_excluded($relative)) {
            continue;
        }
        $files[] = $relative;
    }
    sort($files);
    $cache[$root] = $files;
    return $cache[$root];
}

function ll_tools_context_pack_is_excluded_directory(string $relative): bool
{
    $relative = trim(str_replace('\\', '/', $relative), '/');
    if ($relative === '') {
        return false;
    }

    foreach (ll_tools_context_pack_excluded_prefixes() as $prefix) {
        $prefix = trim($prefix, '/');
        if ($relative === $prefix || strpos($relative . '/', $prefix . '/') === 0) {
            return true;
        }
    }

    return false;
}

function ll_tools_context_pack_excluded_prefixes(): array
{
    return [
        '.git/',
        'vendor/',
        'node_modules/',
        'tests/vendor/',
        'tests/e2e/node_modules/',
        'tests/e2e/playwright-report/',
        'tests/e2e/test-results/',
        'tests/e2e/blob-report/',
        'offline-app-builder/',
        'dist/',
        'test-results/',
        'playwright-report/',
        'blob-report/',
    ];
}

function ll_tools_context_pack_is_excluded(string $relative): bool
{
    foreach (ll_tools_context_pack_excluded_prefixes() as $prefix) {
        if (strpos($relative, $prefix) === 0) {
            return true;
        }
    }

    return preg_match('/\.(mo|l10n\.php|png|jpe?g|gif|webp|mp3|wav|zip|pdf|sqlite|db|woff2?|ttf|otf)$/i', $relative) === 1;
}

function ll_tools_context_pack_pattern_regex(string $pattern): string
{
    $quoted = preg_quote($pattern, '#');
    $quoted = str_replace('\*\*', '.*', $quoted);
    $quoted = str_replace('\*', '[^/]*', $quoted);
    $quoted = str_replace('\?', '[^/]', $quoted);
    return '#^' . $quoted . '$#';
}

function ll_tools_context_pack_extract_anchors(string $path, string $contents): array
{
    if ($contents === '') {
        return [];
    }

    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!in_array($extension, ['php', 'js'], true)) {
        return [];
    }

    $patterns = [
        '/\bfunction\s+([A-Za-z0-9_]+)/',
        '/\bclass\s+([A-Za-z0-9_]+)/',
        '/\badd_shortcode\(\s*[\'"]([^\'"]+)/',
        '/\bregister_rest_route\(\s*[\'"]([^\'"]+)/',
        '/wp_ajax_([A-Za-z0-9_]+)/',
        '/\bwp_localize_script\(\s*[\'"][^\'"]+[\'"]\s*,\s*[\'"]([^\'"]+)/',
        '/\b(?:test|it)\(\s*[\'"]([^\'"]+)/',
        '/public\s+function\s+(test[A-Za-z0-9_]+)/',
    ];

    $anchors = [];
    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $contents, $matches)) {
            foreach ($matches[1] as $match) {
                $anchor = trim((string) $match);
                if ($anchor !== '') {
                    $anchors[] = $anchor;
                }
            }
        }
    }

    $anchors = array_values(array_unique($anchors));
    return array_slice($anchors, 0, 18);
}

function ll_tools_context_pack_render_markdown(
    string $root,
    string $packName,
    array $pack,
    array $metadata,
    array $sourceRows,
    array $missing,
    array $settings
): string {
    $markdown = "---\n";
    foreach ($metadata as $key => $value) {
        if (is_array($value)) {
            continue;
        }
        $markdown .= $key . ': ' . ll_tools_context_pack_yaml_scalar((string) $value) . "\n";
    }
    $markdown .= "sources:\n";
    foreach ($sourceRows as $row) {
        $markdown .= '  - path: ' . ll_tools_context_pack_yaml_scalar($row['path']) . "\n";
        $markdown .= '    lines: ' . (int) $row['lines'] . "\n";
        $markdown .= '    bytes: ' . (int) $row['bytes'] . "\n";
        $markdown .= '    sha256: ' . ll_tools_context_pack_yaml_scalar($row['sha256']) . "\n";
        $markdown .= '    recent_changes: ' . (int) $row['recent_changes'] . "\n";
        $markdown .= '    change_rank: ' . ($row['change_rank'] === null ? 'null' : (int) $row['change_rank']) . "\n";
        $markdown .= '    change_band: ' . ll_tools_context_pack_yaml_scalar($row['change_band']) . "\n";
        $markdown .= '    anchors: [' . implode(', ', array_map('ll_tools_context_pack_yaml_scalar', $row['anchors'])) . "]\n";
    }
    $markdown .= "---\n\n";

    $markdown .= '# LL Tools Context Pack: ' . $packName . "\n\n";
    $markdown .= "## Purpose\n\n" . $pack['description'] . "\n\n";
    $markdown .= "## Load When\n\n" . $pack['load_when'] . "\n\n";
    if (!empty($pack['signals'])) {
        $markdown .= "## Task Signals\n\n";
        foreach ($pack['signals'] as $signal) {
            $markdown .= '- ' . $signal . "\n";
        }
        $markdown .= "\n";
    }
    $markdown .= "## Hard Invariants\n\n";
    foreach ($pack['invariants'] as $invariant) {
        $markdown .= '- ' . $invariant . "\n";
    }
    $markdown .= "\n## Source Index\n\n";
    $markdown .= "| Path | Lines | Bytes | Change Signal | Anchors |\n";
    $markdown .= "| --- | ---: | ---: | --- | --- |\n";
    foreach ($sourceRows as $row) {
        $markdown .= '| `' . $row['path'] . '` | ' . (int) $row['lines'] . ' | ' . (int) $row['bytes'] . ' | '
            . ll_tools_context_pack_table_cell(ll_tools_context_pack_change_signal($row)) . ' | '
            . ll_tools_context_pack_table_cell(implode(', ', $row['anchors'])) . " |\n";
    }

    $markdown .= ll_tools_context_pack_render_change_frequency($sourceRows, $settings);

    $markdown .= "\n## Hooks/Routes/Shortcodes/Globals\n\n";
    foreach ($sourceRows as $row) {
        $important = array_values(array_filter($row['anchors'], static function (string $anchor): bool {
            return preg_match('/^(ll_|LL_|wp_ajax_|[a-z0-9_-]+\/v[0-9]|[A-Za-z0-9_-]+$)/', $anchor) === 1;
        }));
        if (!$important) {
            continue;
        }
        $markdown .= '- `' . $row['path'] . '`: ' . implode(', ', array_slice($important, 0, 10)) . "\n";
    }

    $testRows = array_values(array_filter($sourceRows, static function (array $row): bool {
        return preg_match('#^tests/(Integration/.+Test\.php|e2e/specs/.+\.spec\.js)$#', $row['path']) === 1;
    }));
    $markdown .= "\n## Focused Tests\n\n";
    if ($testRows) {
        foreach ($testRows as $row) {
            $markdown .= '- `' . $row['path'] . "`\n";
        }
    } else {
        $markdown .= "_No focused tests matched the configured patterns._\n";
    }

    if ($missing) {
        $markdown .= "\n## Excluded Or Missing Sources\n\n";
        foreach ($missing as $pattern) {
            $markdown .= '- `' . $pattern . "` did not match this checkout\n";
        }
    }

    if (!$settings['manifest_only']) {
        $markdown .= "\n## Bounded Excerpts\n";
        foreach ($sourceRows as $row) {
            if ($settings['max_chars'] > 0 && strlen($markdown) >= $settings['max_chars']) {
                $markdown .= "\n_Context pack character budget reached; remaining excerpts omitted._\n";
                break;
            }
            $markdown .= ll_tools_context_pack_file_excerpt($root, $row['path'], $settings, strlen($markdown));
        }
    }

    if ($settings['max_chars'] > 0 && strlen($markdown) > $settings['max_chars']) {
        $markdown = substr($markdown, 0, $settings['max_chars']) . "\n\n[truncated by context pack character budget]\n";
    }

    return $markdown;
}

function ll_tools_context_pack_file_excerpt(string $root, string $path, array $settings, int $currentChars): string
{
    $absolute = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    if (!is_file($absolute)) {
        return '';
    }

    $contents = (string) file_get_contents($absolute);
    if ($contents === '') {
        return '';
    }

    $remaining = $settings['max_chars'] > 0 ? $settings['max_chars'] - $currentChars : PHP_INT_MAX;
    if ($remaining < 600) {
        return '';
    }

    $maxFileChars = min((int) $settings['max_file_chars'], $remaining - 200);
    $lines = preg_split('/\r\n|\r|\n/', $contents);
    $lineLimit = min(count($lines), (int) $settings['excerpt_lines']);
    $excerpt = implode("\n", array_slice($lines, 0, $lineLimit));
    if (strlen($excerpt) > $maxFileChars) {
        $excerpt = substr($excerpt, 0, $maxFileChars);
    }

    $language = ll_tools_context_pack_language_for_path($path);
    $suffix = (count($lines) > $lineLimit || strlen($contents) > strlen($excerpt)) ? "\n\n[excerpt truncated]" : '';

    return "\n### {$path}\n\n```{$language}\n" . $excerpt . $suffix . "\n```\n";
}

function ll_tools_context_pack_render_change_frequency(array $sourceRows, array $settings): string
{
    $historyMonths = (int) ($settings['history_months'] ?? 0);
    if ($historyMonths <= 0) {
        return "\n## Change Frequency Signals\n\n_Disabled for this pack run._\n";
    }

    $maxRows = max(0, (int) ($settings['max_change_files'] ?? 12));
    if ($maxRows === 0) {
        return '';
    }

    $changedRows = array_values(array_filter($sourceRows, static function (array $row): bool {
        return (int) $row['recent_changes'] > 0;
    }));
    usort($changedRows, static function (array $a, array $b): int {
        $changeCompare = (int) $b['recent_changes'] <=> (int) $a['recent_changes'];
        if ($changeCompare !== 0) {
            return $changeCompare;
        }
        return strcmp($a['path'], $b['path']);
    });

    $quietRows = array_values(array_filter($sourceRows, static function (array $row): bool {
        return (int) $row['recent_changes'] === 0;
    }));
    usort($quietRows, static function (array $a, array $b): int {
        return strcmp($a['path'], $b['path']);
    });

    $markdown = "\n## Change Frequency Signals\n\n";
    $markdown .= "Counts are based on git commits that touched each file in the last {$historyMonths} months. ";
    $markdown .= "Use them as a triage clue, not as proof that a file is the right or wrong place to edit.\n\n";

    $markdown .= "### Most Changed Files In This Pack\n\n";
    if ($changedRows) {
        foreach (array_slice($changedRows, 0, $maxRows) as $row) {
            $markdown .= '- `' . $row['path'] . '`: ' . ll_tools_context_pack_change_signal($row) . "\n";
        }
    } else {
        $markdown .= "_No files in this pack were touched in the selected history window._\n";
    }

    $markdown .= "\n### Quiet Files In This Pack\n\n";
    if ($quietRows) {
        foreach (array_slice($quietRows, 0, $maxRows) as $row) {
            $markdown .= '- `' . $row['path'] . "`: quiet 0\n";
        }
    } else {
        $markdown .= "_Every file in this pack was touched in the selected history window._\n";
    }

    return $markdown;
}

function ll_tools_context_pack_change_signal(array $row): string
{
    $band = (string) ($row['change_band'] ?? 'quiet');
    $changes = (int) ($row['recent_changes'] ?? 0);
    if ($changes === 0) {
        return 'quiet 0';
    }

    $rank = $row['change_rank'] ?? null;
    $rankText = is_int($rank) ? ', rank #' . $rank : '';
    return $band . ' ' . $changes . $rankText;
}

function ll_tools_context_pack_language_for_path(string $path): string
{
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $map = [
        'php' => 'php',
        'js' => 'javascript',
        'css' => 'css',
        'json' => 'json',
        'sh' => 'bash',
        'md' => 'markdown',
        'html' => 'html',
    ];
    return $map[$extension] ?? '';
}

function ll_tools_context_pack_render_for_format(array $result, string $format, bool $stdout = false): string
{
    if ($format === 'json') {
        return json_encode(ll_tools_context_pack_json_payload($result), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }
    if ($format === 'both' && $stdout) {
        return $result['markdown'] . "\n\n<!-- JSON sidecar omitted on stdout; use --format json for machine output. -->\n";
    }
    return $result['markdown'];
}

function ll_tools_context_pack_emit_auxiliary_result(string $root, string $output, string $slug, string $format, array $result): void
{
    if ($output === '' || $output === '-') {
        echo ll_tools_context_pack_render_auxiliary_for_format($result, $format, $output === '-');
        return;
    }

    $target = ll_tools_context_pack_auxiliary_output_target($root, $output, $slug, $format);
    $dir = dirname($target);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        fwrite(STDERR, "Unable to create output directory: {$dir}\n");
        exit(1);
    }

    if ($format === 'json') {
        file_put_contents($target, ll_tools_context_pack_render_auxiliary_for_format($result, 'json'));
        echo "Wrote {$target}\n";
        return;
    }

    file_put_contents($target, $result['markdown']);
    echo "Wrote {$target}\n";

    if ($format === 'both') {
        $jsonTarget = preg_replace('/\.[^.]+$/', '.json', $target);
        if (!is_string($jsonTarget) || $jsonTarget === '') {
            $jsonTarget = $target . '.json';
        }
        file_put_contents($jsonTarget, ll_tools_context_pack_render_auxiliary_for_format($result, 'json'));
        echo "Wrote {$jsonTarget}\n";
    }
}

function ll_tools_context_pack_render_auxiliary_for_format(array $result, string $format, bool $stdout = false): string
{
    if ($format === 'json') {
        return json_encode(ll_tools_context_pack_auxiliary_json_payload($result), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }
    if ($format === 'both' && $stdout) {
        return $result['markdown'] . "\n\n<!-- JSON sidecar omitted on stdout; use --format json for machine output. -->\n";
    }
    return $result['markdown'];
}

function ll_tools_context_pack_auxiliary_json_payload(array $result): array
{
    if (isset($result['payload'])) {
        return $result['payload'];
    }

    $payload = $result;
    unset($payload['markdown']);
    return $payload;
}

function ll_tools_context_pack_json_payload(array $result): array
{
    return [
        'metadata' => $result['metadata'],
        'pack' => $result['pack'],
        'sources' => $result['sources'],
        'missing' => $result['missing'],
    ];
}

function ll_tools_context_pack_auxiliary_output_target(string $root, string $output, string $slug, string $format): string
{
    $resolved = ll_tools_context_pack_resolve_output_path($root, $output);
    if (pathinfo($resolved, PATHINFO_EXTENSION) !== '') {
        return $resolved;
    }

    return rtrim($resolved, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $slug . '.' . ($format === 'json' ? 'json' : 'md');
}

function ll_tools_context_pack_output_target(string $root, string $output, string $packName, string $format): string
{
    if ($output !== '' && $output !== '-') {
        $resolved = ll_tools_context_pack_resolve_output_path($root, $output);
        if (count(pathinfo($resolved)) > 1 && pathinfo($resolved, PATHINFO_EXTENSION) !== '') {
            return $resolved;
        }
        return rtrim($resolved, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $packName . '-context.' . ($format === 'json' ? 'json' : 'md');
    }

    return $root . DIRECTORY_SEPARATOR . 'test-results' . DIRECTORY_SEPARATOR . 'ai-context' . DIRECTORY_SEPARATOR
        . $packName . '-context.' . ($format === 'json' ? 'json' : 'md');
}

function ll_tools_context_pack_write_result(array $result, string $target, string $format): void
{
    $dir = dirname($target);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        fwrite(STDERR, "Unable to create output directory: {$dir}\n");
        exit(1);
    }

    if ($format === 'json') {
        file_put_contents($target, ll_tools_context_pack_render_for_format($result, 'json'));
        echo "Wrote {$target}\n";
        return;
    }

    file_put_contents($target, $result['markdown']);
    echo "Wrote {$target}\n";

    if ($format === 'both') {
        $jsonTarget = preg_replace('/\.[^.]+$/', '.json', $target);
        if (!is_string($jsonTarget) || $jsonTarget === '') {
            $jsonTarget = $target . '.json';
        }
        file_put_contents($jsonTarget, ll_tools_context_pack_render_for_format($result, 'json'));
        echo "Wrote {$jsonTarget}\n";
    }
}

function ll_tools_context_pack_resolve_output_path(string $root, string $output): string
{
    if (preg_match('/^[A-Za-z]:[\/\\\\]/', $output) === 1 || strpos($output, DIRECTORY_SEPARATOR) === 0) {
        return $output;
    }

    return $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $output);
}

function ll_tools_context_pack_git(string $root, array $args): string
{
    $command = 'git';
    foreach ($args as $arg) {
        $command .= ' ' . escapeshellarg($arg);
    }
    $descriptorSpec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($command, $descriptorSpec, $pipes, $root);
    if (!is_resource($process)) {
        return '';
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    return $status === 0 ? trim((string) $stdout) : '';
}

function ll_tools_context_pack_yaml_scalar(string $value): string
{
    if ($value === '') {
        return '""';
    }
    return '"' . str_replace('"', '\"', $value) . '"';
}

function ll_tools_context_pack_table_cell(string $value): string
{
    $value = str_replace('|', '\\|', $value);
    return $value === '' ? '_none_' : $value;
}
