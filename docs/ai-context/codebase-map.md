# Codebase navigation map

Use this as the short source-to-test index. Follow the owning implementation,
then its tests; filenames and symbols below are search anchors, not a promise
that a historical line number or test count is still current. The detailed
[architecture](../../CODEBASE_ARCHITECTURE.md) remains canonical for invariants,
data definitions, template order, and direct bootstrap includes.

## Choose the right reference

| Need | Reference |
| --- | --- |
| User-facing features, installation, shortcode examples | [README](../../README.md) |
| Route a report to a bounded source/test context pack | [Task router](task-router.md), [pack commands](README.md) |
| Runtime lifecycle, CPTs/taxonomies, routes, cache and privacy invariants | [Architecture](../../CODEBASE_ARCHITECTURE.md) |
| Test selection, fixtures, runtime setup and troubleshooting | [Testing playbook](../../tests/AI_TESTING_PLAYBOOK.md), [test setup](../../tests/README.md) |
| Hot paths, growth dimensions, budgets and benchmark profiles | [Performance architecture](../PERFORMANCE_ARCHITECTURE.md), [benchmark runbook](../../tests/performance/README.md) |
| Authenticated HTTP operations, job workflow and response contracts | [REST automation](../REST_AUTOMATION.md) |
| Trusted server-side maintenance, dry runs and resume files | [CLI automation](../CLI_AUTOMATION.md) |
| Dictionary/corpus cleanup and metadata planning | [Data cleanup](../AI_DATA_CLEANUP.md) |
| Legacy lesson/prerequisite conversion | [Migration runbook](../LEGACY_LESSON_MIGRATION_RUNBOOK.md) |
| Public crawler discovery and machine-readable exports | [Crawler support](../AI_CRAWLER_SUPPORT.md) |
| Native LMS, Moodle LTI pilot and provider acceptance gates | [LMS plan and contracts](../LMS_INTEGRATION_PLAN.md), [Moodle setup](../MOODLE_SETUP.md), [Classroom setup](../GOOGLE_CLASSROOM_SETUP.md) |
| Public/core locale coverage, source policy and wording | [Translation manifest](../../languages/PUBLIC_UI_TRANSLATION_MANIFEST.md), [public guidelines](../../languages/PUBLIC_UI_TRANSLATION_GUIDELINES.md), [Turkish](../../languages/TURKISH_TRANSLATION_GUIDELINES.md), [German](../../languages/GERMAN_TRANSLATION_GUIDELINES.md) |
| Stable ZIP contents and branch/version publication gates | [Releasing](../../RELEASING.md) |
| Native APK builder and upstream ownership | [Builder README](../../offline-app-builder/README.md), [provenance](../../offline-app-builder/UPSTREAM_PROVENANCE.md) |

## Runtime and data ownership

Source paths are relative to the repository root. Test basenames refer to
`tests/Integration/`; browser specs refer to `tests/e2e/specs/`. Use the router
for complete context-pack manifests; this table deliberately lists entry points
and representative guards rather than every file.

| Surface | Owning source and useful symbols | Start with these tests |
| --- | --- | --- |
| Activation, compatibility, update channels | `language-learner-tools.php`; `LL_TOOLS_VERSION`, `ll_tools_should_boot_update_checker` | `PhpCompatibilityTest.php`, `PluginUpdateUiTest.php`, `ReleasePluginScriptTest.php` |
| Module loading, shared assets, theme overrides | `includes/bootstrap.php`, `includes/assets.php`, `includes/template-loader.php`; `ll_tools_should_load_admin_modules`, `ll_enqueue_asset_by_timestamp`, `ll_tools_locate_template` | `AssetEnqueueTest.php`, `TemplateLoaderTest.php`, `maintenance-doc-contracts.spec.js` |
| Deferred schema and transient maintenance | `includes/lib/schema-maintenance.php`, `includes/lib/static-cache-maintenance.php`, `includes/lib/expired-transient-maintenance.php`; callback allowlist, exact-owner leases, static-file cleanup cooldowns, cron continuations; indexed per-prefix transient selection with global oldest-first cap before value hydration and a soft deadline permitting one guarded attempt after slow selection | `SchemaMaintenanceAdmissionTest.php`, `PublicStaticCacheTest.php`, `ExpiredTransientMaintenanceTest.php`, `MultisiteRegistrationAndMaintenanceTest.php` |
| Login/registration, roles, private wordsets | `includes/login-window.php`, `includes/lib/learner-registration-settings.php`, `includes/lib/public-ajax-resource-guards.php`, `includes/user-roles/`, `includes/taxonomies/wordset-taxonomy.php` | `LoginWindowLoginTest.php`, `LoginWindowRegistrationTest.php`, `CategoryPrivacyAccessTest.php`, `AdminToolCapabilityTest.php`, `private-wordset-access-wp.spec.js` |
| Words/audio/images, categories, option rules | `includes/post-types/`, `includes/taxonomies/`, `includes/lib/word-option-rules.php`; `ll_tools_get_category_quiz_config`, `ll_tools_quiz_requires_audio` | `WordCategoryCountHelperRegressionTest.php`, `SpecificWrongAnswersPayloadTest.php`, `PromptCardQuizPayloadTest.php` |
| Wordset ownership/isolation and generated-page reconciliation | `includes/wordset-isolation.php`, `includes/pages/quiz-pages.php`, `includes/pages/vocab-lesson-pages.php`; migration state, scoped epochs, deferred full sync; `ll_tools_mutation_job_is_locked` observes connection-owned children even after state becomes inactive | `WordsetIsolationMigrationTest.php`, `QuizPagesScopedContentEpochTest.php`, `VocabLessonReconciliationJobTest.php`, `PageReconciliationWorkerTest.php`, `QuizPageFailOpenMaintenanceTest.php`, `VocabLessonFailOpenMaintenanceTest.php` |
| Quiz/embed routes and shell | `includes/pages/quiz-pages.php`, `includes/pages/embed-page.php`, `includes/flashcard-shell.php`, `includes/shortcodes/flashcard-widget.php`, `templates/quiz-page-template.php` | `FlashcardShellRendererTest.php`, `FlashcardWidgetFlowTest.php`, `quiz-popup-open-close.spec.js` |
| Quiz payloads, selection and modes | `includes/lib/flashcard-payload-materializer.php`, `includes/taxonomies/word-category-taxonomy.php`, `js/flashcard-widget/{main,loader,selection,cards}.js`, `js/flashcard-widget/modes/` | `FlashcardPayloadMaterializerTest.php`, `LargeWordsetQuizHotPathBoundedTest.php`, `quiz-mode-transitions.spec.js`, `flashcard-loader-wordset-isolation.spec.js` |
| Canonical wordset/lesson routes and legacy compatibility | `includes/lib/content-routes.php`, loaded at the original vocab routing boundary; short `/{wordset}/`, `/{wordset}/{view}/` and `/{wordset}/{lesson}/` links, three compatibility rules for `/wordsets/`, bounded lookups and request-local negative conflict proofs, current access before redirects, real-path/query fallback | `ContentRoutesTest.php`, `WordsetCanonicalUrlTest.php`, `private-wordset-access-wp.spec.js` |
| Wordset home, settings, search and buttons | `includes/pages/wordset-pages.php`, `js/wordset-pages.js`, `includes/lib/wordset-category-search-index.php`, `includes/shortcodes/wordset-buttons-shortcode.php` | `WordsetPageDeferredStudyCatalogResourceTest.php`, `WordsetPageLazyCardsAjaxTest.php`, `WordsetButtonsShortcodeTest.php`, `WordsetSettingsCustomUiTest.php` |
| Authorized private navigation while counts rebuild | `ll_tools_get_wordset_button_navigation_manifest_items`, `ll_tools_wordset_buttons_shortcode_navigation_html`; private hydrating cards do not require a public manifest, and `manifest_found` remains accurate | `WordsetButtonsShortcodeTest.php`, `private-wordset-access-wp.spec.js`; current visibility must be complete, provisional counts never publish, and fallback adds no word/audio scans |
| Manual category order and first-lesson dates | `includes/taxonomies/wordset-taxonomy.php`; `ll_tools_wordset_get_category_manual_order`, `ll_tools_wordset_get_vocab_lesson_category_created_timestamps` | `WordsetManualOrderingResourceTest.php`, `WordsetCategoryOrderingAtomicSaveTest.php` |
| Wordset grammar symbols, configuration and bounded grammar label rewrites | `includes/lib/wordset-grammar.php`, loaded by `includes/taxonomies/wordset-taxonomy.php` at the original registration boundary | `WordsetAdvancedGrammarSettingsParityTest.php`, `WordsetGrammarRewriteJobTest.php`, `WordsetGrammarRewriteReliabilityTest.php` |
| Vocab lesson/grid, manager edits, bounded rank tables | `includes/pages/vocab-lesson-pages.php`, `includes/shortcodes/word-grid-shortcode.php`, `includes/lib/word-grid-bulk-operations.php`, `includes/shortcodes/ranked-word-list-shortcode.php`, `js/word-grid.js` | `VocabLessonDeferredGridTest.php`, `WordGridBulkEditStateTest.php`, `RankedWordListShortcodeTest.php`, `vocab-lesson-bulk-editor-mobile.spec.js` |
| Recorder, upload, processing, transcription | `includes/shortcodes/audio-recording-shortcode.php`, `includes/lib/recorder-mutations.php`, `includes/lib/recording-history.php`, `includes/pages/wordset-transcription-review.php`, `includes/admin/uploads/`, `includes/admin/audio-processor-admin.php`, `includes/admin/ipa-keyboard-admin.php`, `js/audio-recorder.js`; [frontend tools](../FRONTEND_RECORDING_TOOLS.md) | `RecorderMutationProtocolTest.php`, `RecordingHistoryTest.php`, `WordsetTranscriptionReviewTest.php`, `AudioUploadMetadataPreservationTest.php`, `IpaKeyboardAdminAjaxTest.php`, `SecurityHardeningRegressionTest.php`, `recording-history.spec.js`, `wordset-transcription-review.spec.js`, `audio-processor-delete-all.spec.js` |
| Category Video export | `includes/lib/category-video-data.php`, `includes/admin/category-video-export.php`, `js/category-video-export.js`, `js/category-video-renderer.js`; [Category Video](../CATEGORY_VIDEO.md) | `CategoryVideoDataTest.php`, `category-video-admin.spec.js`, `category-video-export.spec.js` |
| Admin quiz-maintenance count | `includes/lib/admin-quiz-counts.php`, required by Words CPT for cron; cache-only notice, per-viewer complete snapshot, bounded category/raw-item and draft/prompt-reference phases; unpublished-content epoch and count-only write-failure fallback | `AdminQuizCountSnapshotTest.php`, `WordsWithoutQuizzableCategoryAdminTaskTest.php` |
| WebP global maintenance notice summary | `includes/lib/webp-optimizer-summary.php`, always loaded for invalidation/cron; cache-only per-viewer snapshot, bounded image pages and 20-step cron driver with deadline checks between steps, separate one-hour summary TTL. The explicit page uses `includes/lib/webp-optimizer-queue.php` for incremental scanning, sorted blocks and stable bulk selections | `WebpOptimizerSummaryTest.php`, `ImageWebpOptimizerAdminTest.php` |
| Global IPA review/validation notice counts | `ll_tools_ipa_keyboard_get_admin_notice_recording_counts_by_wordset` in `includes/admin/ipa-keyboard-admin.php`; selective flagged metadata candidates, exact distinct counts and any matching validation row | `IpaKeyboardAdminAjaxTest.php` |
| Whole-wordset IPA inventory and letter aids | `includes/lib/ipa-keyboard-analysis.php`, `includes/lib/ipa-keyboard-inventory.php`; shared by admin, grid and detached modal, bounded cron rebuild with compatible last-complete fallback | `IpaKeyboardInventoryTest.php`, `WordGridIpaKeyboardSortTest.php`, `WordGridIpaLanguageCasingTest.php`, `IpaKeyboardAdminAjaxTest.php` |
| Complete source reads and poisoned-cache recovery | `includes/lib/complete-source-reads.php`; export wrapper retains its error contract, admin counts use an internal retry error; touched post/term/user metadata, relationship and option caches are evicted on SQL or explicit incomplete-read failure | `ExportBundleRegressionTest.php`, `AdminQuizCountSnapshotTest.php` |
| Category Video source and browser export | `includes/lib/category-video-data.php`, `includes/admin/category-video-export.php`, `js/category-video-export.js`, `js/category-video-renderer.js`; [video contracts](../CATEGORY_VIDEO.md) | `CategoryVideoDataTest.php`, `category-video-admin.spec.js`, `category-video-controller.spec.js`, `category-video-export.spec.js`; complete nested reads and one speaker rule; incremental rows, retained output provenance, preflight and serialized native decode |
| Copy/Split Word | `includes/lib/word-copy.php`, `includes/pages/wordset-editor.php`, `js/word-copy-dialog.js`; [frontend tools](../FRONTEND_RECORDING_TOOLS.md) | `WordCopySplitTest.php`, `SplitWordReturnFlowTest.php`, `word-copy-dialog.spec.js` |
| Audio metadata and orphaned-media protection | `includes/lib/audio-file-analysis.php`, `includes/admin/orphan-media-admin.php`; [getID3 provenance](../../vendor/getid3/UPSTREAM.md) | `AudioFileAnalysisTest.php`, `OrphanMediaAdminTest.php`; shared scoped analyzer, restorable and directly linked media, fresh references before deletion |
| Image matching, optimization and delivery | `includes/lib/{ll-matching,image-match-index,media-proxy,image-aspect}.php`, `includes/admin/{audio-image-matcher,image-webp-optimizer-admin,image-aspect-normalizer-admin}.php`; catalog aspect buckets share only detected ratios across equal category scopes, with live configuration/visibility and authoritative version fences | `AudioUploadImageMatchIndexTest.php`, `ImageAspectNormalizationEligibilityTest.php`, `MediaProxyFallbackCacheTest.php`, `ImageWebpOptimizerAdminTest.php`, `image-webp-optimizer-mutations.spec.js` |
| REST, metadata plans, imports/undo and site sync | `includes/api/{automation-rest,word-metadata-plan-rest}.php`, `includes/admin/export-import.php`, `includes/lib/site-sync.php`, `includes/cli/`, `bin/` | `AutomationRestApiTest.php`, `MetadataUpdateBatchJobTest.php`, `AdminImportAjaxJobFlowTest.php`, `ImportHistoryUndoTest.php`, `SiteSyncTest.php`, `site-sync-admin-orchestration.spec.js` |
| Mutation ownership, durable checkpoints and recovery | `includes/lib/mutation-job-state.php`, `includes/admin/export-import.php`, `includes/api/word-metadata-plan-rest.php`, `js/export-import-admin.js` | `MutationJobReliabilityTest.php`, `import-job-recovery.spec.js` |
| File-backed export admission, source reads and append recovery | `includes/lib/export-job-files.php`, loaded by `includes/admin/export-import.php`; retained per-token lock sidecars, atomic manifests, append offsets and `ll_tools_export_with_complete_source_reads` | `ExportWorkerReliabilityTest.php`, `ExportBundleRegressionTest.php` |
| Nested database transaction ownership | `includes/lib/database-transactions.php`; `ll_tools_database_begin_scope`, `ll_tools_database_commit_scope`, `ll_tools_database_rollback_scope` | `DatabaseTransactionOwnershipTest.php`; failed savepoint probes must preserve the caller's pending writes |
| Recording text and review write serialization | `includes/lib/recording-metadata.php`; `ll_tools_recording_write_run`, `ll_tools_recording_update_post_meta` | `RecordingMetadataWriteTest.php`, `WordsetTranscriptionReviewTest.php`, `IpaKeyboardAdminAjaxTest.php`; see [frontend tools](../FRONTEND_RECORDING_TOOLS.md) |
| CLI resume identity and frozen target selection | `includes/cli/cli-support.php`, `includes/cli/class-ll-tools-cli-command.php`; `ll_tools_cli_bind_resume_plan`, `ll_tools_cli_resume_select_rows` | `CliResumePlanTest.php` |
| Dictionary, static HTML cache, crawler exports | `includes/lib/dictionary-*.php`, `includes/lib/public-static-cache.php`, `includes/lib/ai-crawler-support.php`, `includes/shortcodes/dictionary-shortcode.php` | `DictionaryFeatureTest.php`, `PublicStaticCacheTest.php`, `PublicStaticCacheLifecycleTest.php`, `AiCrawlerSupportTest.php`, `dictionary-shortcode-deferred-toolbar.spec.js` |
| Locale selection, strings and generated catalogs | `includes/i18n/language-switcher.php`, `languages/tier2-public-ui-sources.php`, `scripts/check-{i18n-source-pot,public-i18n}.php`, `scripts/update-i18n.sh` | `PublicUiTranslationManifestTest.php`, `language-switcher-post.spec.js`, `maintenance-doc-contracts.spec.js` |
| Learner progress, preferences and reporting | `includes/user-progress.php`, `includes/user-study.php`, `includes/user-progress-report-data.php`, `js/flashcard-widget/progress-tracker.js` | `UserProgressAtomicityTest.php`, `UserProgressEventPayloadGuardTest.php`, `UserProgressPracticeResultTest.php`, `UserProgressReportTest.php` |
| Progress schema readiness and study recommendations | `includes/user-progress-schema.php`, `includes/user-study-recommendations.php`, loaded by `includes/user-progress.php` at the original boundaries | `UserProgressSchemaTest.php`, `UserProgressAtomicityTest.php`, `UserProgressRecommendationTest.php`; retain public names and schema-hook order |
| Class membership mutation source completeness | `ll_tools_teacher_class_read_membership_ids`, `ll_tools_teacher_class_mutate_student_membership` in `includes/teacher-classes.php` | `TeacherClassesTest.php`; fresh initial/readback metadata reads under existing user/class locks, rollback and cache eviction on query failure |
| Games, content lessons, corpus review and legacy bridges | `includes/pages/wordset-games.php`, `includes/pages/content-lesson-pages.php`, `includes/content-lesson-progress.php`, `includes/lib/internal-review-notes.php`, `includes/migrations/legacy-content-lessons.php` | `WordsetGamesTest.php`, `ContentLessonProgressTest.php`, `InternalReviewNotesTest.php`, `LegacyContentLessonMigrationTest.php` |
| Teacher classes, assignments, grade delivery, Moodle/LTI, Classroom | `includes/teacher-classes.php`, `includes/lms/`, `includes/api/lms-rest.php`, `includes/admin/lti-integration.php`, `includes/admin/google-classroom-integration.php` | `TeacherClassesTest.php`, `LmsAssignmentFoundationTest.php`, `LmsAssignmentExperienceTest.php`, `LmsRestApiTest.php`, `LmsGradeDeliveryTest.php`, `LtiFoundationTest.php`, `LtiAccountsTest.php`, `GoogleClassroomFoundationTest.php` |
| Privacy lifecycle and offline sync/export | `includes/privacy.php`, `includes/offline-app-sync.php`, `includes/admin/offline-app-export.php`, `offline-app/offline-app.js`, `js/flashcard-widget/progress-tracker.js` | `LmsPrivacyLifecycleTest.php`, `UserProgressRetentionTest.php`, `OfflineAppSyncTest.php`, `OfflineAppExportTest.php`, `offline-app-sync-error-wp.spec.js` |
| Offline shell assets and speaking score calculation | `ll_tools_offline_app_runtime_assets`, `ll_tools_offline_app_export_write_shell` in `includes/admin/offline-app-export.php`; `offline-app/speaking-score.js` before `offline-app/offline-app.js` | `OfflineAppExportTest.php`, `offline-app-shell-launcher.spec.js`; both export paths share copy inventory and shell ordering, and failed file writes cannot publish a successful bundle |
| Pending browser audio requests | `js/flashcard-widget/audio-visualizer.js`, `js/wordset-games.js`; invalidate pending resume/microphone requests on stop, pause, replacement or close | `audio-visualizer-lifecycle.spec.js`, `wordset-games-space-shooter.spec.js` |
| Local transcription cancellation | `js/word-grid.js`; callbacks retain their own abort controller so a canceled request cannot mutate or abort its successor | `vocab-lesson-transcription-batches.spec.js` |

## Boundaries that filenames can hide

- Offline study preferences, the saved session and pending progress each distinguish an unreadable storage record from a missing record. Merge edits made during failed reads into the recovered record. Browser regressions are in `flashcard-study-prefs-save.spec.js`, `prompt-card-progress-tracker.spec.js` and `offline-app-shell-launcher.spec.js`.

- `includes/admin/` does not mean admin-only. Bootstrap always loads shared
  upload handlers, API integrations, word-option rules, and the example-sentence
  migration worker. Most other admin modules load for admin/WP-CLI/tests.
- `includes/pages/embed-page.php` enters through template routing. The direct
  bootstrap include index is intentionally not a transitive module inventory.
- `includes/api/word-metadata-plan-rest.php` is loaded by `automation-rest.php`.
  Follow delegated callbacks and lower-level writes when reviewing a route.
- `includes/lib/wordset-grammar.php` is loaded by `wordset-taxonomy.php`, not
  directly by bootstrap. Grammar term hooks and the rewrite worker retain that
  load order; the taxonomy file owns forms and save orchestration.
- `includes/lib/database-transactions.php` is required by transaction-owning
  modules. A failed savepoint probe must never justify `START TRANSACTION`;
  begin a new transaction only after a successful missing-savepoint probe and
  a verified autocommit connection. Grammar rewrite jobs separately depend on
  `mutation-job-state.php` for checkpoint and lock ownership.
- `offline-app/offline-app.js` ships in the plugin; `offline-app-builder/` is
  repository-only packaging/native tooling. The offline context pack includes
  the builder README, preparation script, and filesystem hardening tests as
  explicit first-party inputs. Native/vendor code remains outside that pack.
- Builder bundle paths are normalized by `offline-app-builder/scripts/input-path.mjs`
  for both preparation and STT injection. Its Node tests cover the platform
  boundary; `offline-app-shell-launcher.spec.js` uses isolated markup and the
  shipped launcher, so it does not depend on an installed WordPress plugin URL.
- `seed-flashcard-widget-start.php` owns the disposable wordset/page used by
  widget startup and offline export progress browser tests. These tests assert
  that fixture instead of searching incidental site content or skipping when
  its controls are absent.
- `vendor/plugin-update-checker/` is a shipped dependency. The large embedded
  Whisper/GGML tree under the builder is upstream code; use its provenance
  record before attributing or changing it. Installed test dependencies and
  generated assets are separate from maintained first-party sources.
- Tests include filesystem-only source contracts, mocked browser tests, local
  WordPress scenarios, and opt-in live/performance suites. Passing one layer
  does not establish another layer's behavior.
- Test-core completeness belongs to `tests/bin/wordpress-test-core.sh`, shared
  by installation and execution; keep multisite bootstrap dependencies in the
  bounded check even when the current run uses the single-site config.
- Browser fixture request guards use `helpers/request-guard.js` and
  `fixtures/request-guard-mu.php` under `tests/e2e/`. Unique MU files affect only
  their verified token/action/POST/expiry scope, with exact username/email for
  signup-mail suppression. `owned-fixture-file.js` retains exclusive publication
  and hash-checked cleanup; `fixture-file-ownership.spec.js` covers these rules.
- Teacher fixtures use `tests/e2e/fixtures/seed-teacher-classes.php` for bounded
  seed/inspect/cleanup with full ownership preflight. Establish category owner,
  self-origin and text/text quiz settings before word insertion with both
  `tax_input` scopes; retain published-status and exact-scope readback. Use
  `helpers/teacher-fixture-cleanup.js` for teardown outside the expired body
  context. `teacher-fixture-cleanup.spec.js` checks lifecycle and mocked PHP
  ownership/publication hooks; `teacher-classes-frontend.spec.js` owns real
  WordPress UI coverage.

## Current references versus review history

[MAINTENANCE_BACKLOG.md](../../MAINTENANCE_BACKLOG.md) contains deliberate
maintenance work and dated verification snapshots. Its dated test counts and
deployment notes are evidence from those runs, not current measurements.

[AUTONOMOUS_CODE_REVIEW_TODO.md](../AUTONOMOUS_CODE_REVIEW_TODO.md) is a historical
overnight review log; June site-specific `STARTERENGLISH_LIVE_*_TODO.md` files
are historical live-check records. Revalidate their unchecked items against
current source before treating them as open defects. Their old cadence and
permission statements do not authorize a new automation, fix or live action.

When a review requests local/private findings, use the gitignored
`docs/CODEBASE_REVIEW_FOLLOWUPS.local.md` and update existing issue IDs on later
passes. See [the review workflow](AGENT_WORKFLOW.md#whole-repository-reviews).
Do not promote its contents into tracked docs unless the task authorizes that.

The Genç-Palu IPA converter preserves the reflexive final high vowel only when
the wordset explicitly sets `word_overrides[xwı]` to `xwı`. The exact IPA-word
helper in `ipa-keyboard-admin.php` keeps real e/ɛ and longer words distinct;
other wordset conventions stay unchanged. `IpaOrthographyConversionTest` guards
this opt-in boundary and the current plain-u profile convention.
