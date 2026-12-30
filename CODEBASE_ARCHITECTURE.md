---
title: Language Learner Tools - Codebase Architecture (AI Guide)
entry_points:
  - language-learner-tools.php
  - includes/bootstrap.php
read_first:
  - language-learner-tools.php
  - includes/bootstrap.php
  - includes/template-loader.php
  - includes/assets.php
  - includes/lib/flashcard-payload-materializer.php
  - includes/lib/word-option-rules.php
  - includes/lib/word-grid-bulk-operations.php
  - includes/api/automation-rest.php
  - includes/api/word-metadata-plan-rest.php
  - includes/lib/mutation-job-state.php
  - includes/lib/site-sync.php
  - includes/pages/quiz-pages.php
  - includes/pages/embed-page.php
  - includes/pages/default-shortcode-page-helper.php
  - includes/pages/recording-page.php
  - includes/pages/editor-hub-page.php
  - includes/shortcodes/flashcard-widget.php
  - includes/shortcodes/editor-hub-shortcode.php
  - includes/shortcodes/audio-recording-shortcode.php
  - includes/user-study.php
  - includes/user-progress.php
  - includes/lms/assignments.php
  - includes/lms/grade-delivery.php
  - includes/lms/google-classroom.php
  - docs/GOOGLE_CLASSROOM_SETUP.md
  - includes/taxonomies/word-category-taxonomy.php
  - includes/taxonomies/wordset-taxonomy.php
  - includes/post-types/words-post-type.php
  - includes/post-types/dictionary-entry-post-type.php
  - includes/post-types/word-audio-post-type.php
  - includes/admin/settings.php
  - includes/admin/audio-processor-admin.php
  - includes/admin/site-sync-admin.php
  - js/flashcard-widget/main.js
  - js/flashcard-widget/selection.js
  - js/flashcard-widget/modes/listening.js
---

# Overview (30-second tour)

Inline quiz launches show loading and bind Close before audio startup or category
hydration. A first-launch failure offers a scoped Retry; replacement chunks keep
their previous results until ready. Close invalidates the pending initialization,
so a late response cannot revive it or clear a newer launch's promise guard.
`flashcard-mixed-presentation-launch.spec.js` covers the actual lesson header
launcher with paused startup, close/reopen and failed audio/category preparation.

Quiz media timeouts retain the selected question, rendered options and progress.
A question that was loading when the page went into the background waits for
the learner to return. On return the same round can recover its pictures and
prompt before becoming interactive. An unfinished prompt gets its normal
readiness window after wake. If it still cannot play, recovery reloads it
once. A newly mounted audio element can briefly report `NETWORK_NO_SOURCE`
while selecting a valid recording. Readiness checks wait for its media events
or the deadline. A persistent failure offers the learner Retry for the same round.
Session and round generations reject late media callbacks after close/restart.
`quiz-results-repeat-restart.spec.js` covers sleep during media loading, slow
audio, repeated failures, unchanged option elements and closed-session completion.

Prepared recorder words serialize text autosaves within the current page and
only apply an acknowledgement to the draft it saved. Explicit blank helper
translations clear the canonical value; omitted fields preserve it. Audio Save
waits for the current text draft and verifies its revision before upload.
`includes/lib/recorder-mutations.php` owns connection locks, seven-day creation
identities, durable database receipts and `ll_get_new_word_text` recovery reads.
The browser retains its operation identity and audio for the current form
session; this is not persisted audio recovery after a reload or browser crash.
Explicit preparation retry reuses the exact request/identity and recovers the
original completed response; interrupted pending receipts never create another
word. Expired identities fail closed even after receipt cleanup. Conditional
text writes reject stale revisions with the current canonical text. The UI
retains local text/audio and requires explicit review before adopting saved text
or saving against its newly displayed revision. Legacy clients may omit revisions;
this is recorder-endpoint concurrency protection, not a transaction across every
editor or a promise to roll back partially applied multi-field writes.
See `RecorderMutationProtocolTest`, `RecordingWorkflowTest` and
`audio-recorder-new-word-submit.spec.js` for the mutation contract.

Recovery controls offer a local download of retained recording audio without
replaying uncertain preparation or text writes. Unchanged recorder target titles do
not fire post-save hooks; revision conflicts and explicit translation clears
keep their existing checks.

The category-catalog AJAX handler treats incomplete visibility separately from
confirmed denial. Retryable source errors retain the client's categories,
checked selections and continuation offset. The shared wordset resolver caches
only completed reads and checks at most two IDs when inferring a sole wordset.
Metadata-plan jobs likewise finish
all decision reads through `ll_tools_with_complete_source_reads()` before a
row writes. A no-write failure checkpoints the completed prefix and preserves
the failing cursor; uncertain postwrite verification retains `pending_step`
and requires explicit recovery. `MutationJobReliabilityTest` and
`FlashcardWidgetCategoryCatalogQueryTest` own these boundaries.

Offline HTTP authentication has a 30-second default request deadline. Speaking
HTTP, browser reference preparation and native bridge waits use a 120-second
default, configurable within 250–120000ms. The deadlines cover response bodies
and required decoding. Unusable reference promises are evicted for Retry. Close,
disconnect, capture replacement and Pause fence late scoring. Native work may
finish after the browser stops waiting. Offline sync exports share one message
catalog and display distinct warnings for queue capacity, lost history and local
storage failure. The 2,500-event bound includes pending and in-flight events.
When the offline journal cannot be read or decoded, preserve its stored bytes
and pause sync. Buffer activity within that cap. After a successful reread,
deduplicate by event UUID, retain the stored device and profile identity, and
replay buffered progress into the recovered state. Offline sign-in maps known
authentication failures to the bundle's message catalog. Browser fixtures cover
stalled headers and bodies, retry, journal recovery, queue capacity and
replacement-session isolation.

Scoped grid and audio shortcodes carry visibility-read completeness separately
from a confirmed access denial. `ll_tools_mark_vocab_visibility_response_incomplete()`
sets a retryable 503 and no-store/private policy before incomplete fallback
output can become a cached empty page; lesson order preparation must not publish
or advance its checkpoint from that context. `VocabShortcodePrivacyTest` owns
the fault/recovery and genuine-denial regressions.

Learner save contention: `ll_tools_user_study_recommendation_payload()` owns the
bounded recommendation window for settings, study-state saves, progress batches,
queue removal, and explicit refreshes. These operations retain the shared user
write/privacy lock; never hydrate the full wordset catalog under that lock.
`postStudyMutation()` serializes page settings writes. `queueStudyPrefsSave()`
serializes quiz preference writes. Online stars use a separate shared transport,
`js/star-save.js`. The quiz, lesson grid and Progress page send only the word IDs
the learner added or removed. The server merges them under the learner's write
lock and verifies the stored list before confirming the tap. Ordinary settings
saves omit stars, and star-change UI events never trigger another write.
These mutations retry only a
typed pre-write lock refusal (at most four attempts, respecting short server
backoff). Quiz retries stay active when the popup closes.
Authentication failures, privacy erasure, and ambiguous transport failures must
not be replayed. Failed optimistic study-state saves retain the latest local
choices, show a localized Saving/Saved/error status with explicit Retry, and
warn before navigation while dirty. Fence acknowledgements at draft change,
including the debounce interval; only the current acknowledged draft is Saved.
Canonical guards are `UserProgressRecommendationTest`,
`OfflineAppSyncTest`, `wordset-study-save-recovery.spec.js`, and
`flashcard-study-prefs-save.spec.js`.

For a compact source-to-test index, start with
[the codebase map](docs/ai-context/codebase-map.md). Use
[the task router](docs/ai-context/task-router.md) to select a context pack;
this document owns the detailed contracts and ordered bootstrap include index.

- WordPress plugin for vocabulary-driven language learning.
- Custom post types for words, dictionary entries, word images, word audio recordings, vocab lessons, content lessons, prompt cards, and teacher classes.
- Taxonomies for word categories, word sets, language, part of speech, and recording types.
- `word-category` is a flat taxonomy in LL Tools behavior. Existing database parent values may exist, but quiz, lesson, editor, import/export, and sync code should ignore parent/child relationships and treat each category term as its own exact entity.
- Category privacy is administrator-managed in both the lesson Category settings popup and the taxonomy form. Isolated categories may add an exact-term `ll_category_visibility_override` restriction; inherited source privacy remains authoritative, allowed-user assignments are preserved, and new sibling copies do not inherit this local restriction. Privacy saves use verified writes and structural cache invalidation.
- Word-editor category choices retain exact in-scope identities, including empty and image-only owned categories. Equal display labels show their unique slugs. Published-word badges use grouped SQL scoped to the current wordset, deduplicate ownerless legacy-source/copy membership, exclude foreign-owned aliases, and show unavailable after a failed read. Detached popup counts must not hydrate all words or media to calculate quiz readiness.
- Flashcard quizzes with multiple modes (practice, learning, listening, gender, self-check) and per-category prompt/option config.
- Quiz mode choices belong to launch controls and results actions. The active quiz has no floating Switch Mode menu or reserved bottom inset; keep `switchMode()` for results restarts and bounded-session cancellation.
- Translated answer labels prefer the main word `translation` over a recording's full sentence translation. Keep `Util.getEffectiveOptionLabel()` and selection's compatibility fallback in agreement so correct answers, distractors and duplicate-label filtering use the same text. A missing main translation retains the existing recording/label/title fallbacks; title-only options and prompt text/audio keep their separate contracts. `tests/e2e/specs/practice-option-constraints.spec.js` guards the rendered number/place-name cases with the actual utility and card renderer.
- Image-plus-text option capacity measures hidden cards together in their normal flex flow, including each incoming caption before accepting it. `Cards.getOptionContentBounds()` owns the padded content/visual-viewport boundary shared by option admission and image fitting; the grid offset includes prompt height and margins. Preserve at least two playable choices, and remeasure wrapping after image reductions. `tests/e2e/specs/flashcard-image-translation-option-render.spec.js` guards capacity, candidate rejection, prompt space and bottom padding across viewport sizes.
- Auto quiz pages under `/quiz/<category>` are generated `ll_quiz_page` records, not normal WordPress Pages; embeddable pages under `/embed/<category>`, wordset hub routes, vocab lesson routes, content lessons, games, and teacher class views.
- Audio workflow: recording interface, bulk uploader, processing/review, recording type management.
- Recording summaries use the single-event hook `ll_tools_send_recording_notification_event`. Opening the audio processor during the quiet window acknowledges the uploads. Once the summary is due, a processor visit preserves it and restores a missing event. Hosts with an external cron runner should include this hook among time-sensitive notifications. See `RecordingWorkflowTest`.
- Admin tools for bulk translation, bulk word import, export/import, site sync, and legacy cleanups.
- Dictionary tooling: TSV import into `ll_dictionary_entry`, grouped sense metadata, snapshot import/export, and a public `[ll_dictionary]` browse/search page.
- Template override system and GitHub update checker (`main` stable via release asset zip, `dev` via branch for testing).

# Production scale invariant
- Large wordsets are normal production data. A single wordset may have thousands of `words` posts and many thousands of `word_audio`, `word_images`, prompt cards, and generated media records.
- Interactive UI, AJAX, shortcode, and game-launch paths should stay bounded by the page size or launch-candidate size. Do not hydrate or iterate a whole wordset's posts just to render a catalog card, count availability, or launch a game.
- The main wordset page shows one row per level when its saved prerequisite graph defines levels. `includes/lib/wordset-curriculum.php` computes graph depths before filtering to visible active lessons. The public level number is depth plus one. The complete lesson catalog remains searchable, including reference material outside the numbered levels.
- The main wordset header keeps the image, title, and linked progress summary visible. Its native Menu disclosure animates unless reduced motion is enabled. It groups wordset tools, language metadata, and the description. Teachers get one Classes shortcut in this header. Sites with the `ll_tools_compact_site_header` option use the existing `wp_body_open` language-switcher hook to place site branding and `[ll_account_menu]` together. On those sites the wordset disclosure retains role-gated Recorder and Site Tools links in a shared row, and the account controls live in the site header. Other sites keep their existing account navigation. Curriculum search starts with a nonempty query and replaces content below the search field. Clearing restores the originating view. Each lesson action takes up to two distinct images from the existing bounded preview source.
- The `[ll_account_menu]` shortcode shows a profile icon by default. Signed-in users also see their initial on a badge attached to the icon. Use `[ll_account_menu expand="auto"]` to show the account controls inline when they fit the available space. The control falls back to its profile button as the container narrows. The `ll_tools_compact_header_expand_account` option enables this behavior in the compact site header on an individual site.
- At narrow widths, the compact site header shows a smaller flag and the active language code, such as EN or TR. The dropdown fits the visible language names and grows when more languages are revealed. Shipped flag images in `media/language-flags/` are public-domain PNGs from [Flagpedia](https://flagpedia.net/about).
- `includes/lib/wordset-level-page.php` binds signed-in activity launches and interval changes to the learner, the page language and the server-issued catalog. Dynamic activity labels follow the language selected on the wordset page even when a learner uses a different WordPress dashboard language. The curriculum overview and the Progress review filter share the complete eligible due list. The Progress table's date filters retain their calendar windows.
- `includes/lib/wordset-level-daily.php` saves the day's eligible goals on the first complete, nonempty overview for each learner and wordset. Transcription review appears first for editors. Gender comes before the vocabulary goals that a correct Gender answer can also advance. The overdue target uses each studied word's shortest interval, a 20% allowance and a minimum of 12 when enough words are due. Below 20 overdue words, the learned-words budget is 100 minus the frozen due count, rounded to the nearest ten and limited by available words. When 20 learned words qualify for Self Check, the board reserves them from Practice and reveals that goal after the other goals are complete. Learned Practice ranks words by their upcoming review deadlines. A word becomes due at the start of its latest direct or contextual study date plus its interval in calendar days in the site timezone. Shared words use their shortest applicable interval. Level summaries, the course board and Progress reuse daily decisions from `includes/lib/review-day-cache.php`. Current study dates, intervals and contextual coverage are checked on each read. In-progress, hard, starred and Gender goals are capped at 50. Introductory Gender uses a smaller teaching set.
- Daily orthography review reuses the course transcription editor's recording permissions and review fields. Each wordset gets its own goal independent of study progress. Flat catalogs load just that goal through the daily transcription summary and keep their normal lesson grid. The queue fetches a bounded list of flagged recordings. Approval keeps the recording's as-spoken text separate from the vocabulary title and IPA, clears the orthography flag, and records a correct Practice outcome plus a daily review receipt. Recording metadata hooks invalidate derived rules and queue validation after spelling edits and reversals. With InnoDB recording metadata, those writes share a transaction. With MyISAM recording metadata, a saved approval intent lets the existing recording lease and progress transaction finish an interrupted approval without crediting it twice. The editor reports an earned receipt even when loading the next recording fails. Undo uses the latest approval’s receipt to restore its previous spelling and review flag, reverse its Practice outcome, and move the recording to the front of the queue. A persisted undo intent can resume an interrupted reversal. Undo checks for later changes to the recording or its credited progress before restoring either. Skip moves the recording to the back without credit. See [Progress word selection](docs/WORDSET_PROGRESS_SELECTION.md).
- The overview returns each goal's target and its count of qualifying words since the site's local midnight. Each completed Self Check answer counts once per goal word, regardless of the result. Correct Practice and Gender answers can advance multiple overlapping vocabulary goals, including work outside the daily buttons. The Gender goal only credits Gender answers. Selecting a goal sends its reason and day. The server verifies current access and returns only the words needed for that activity. The gallery presents unfinished goals first. The goals scroll horizontally by touch, trackpad or keyboard. A soft blur marks each edge where a goal button extends out of view. Completed goals stay at the end as compact tiles with a bullseye above the activity icon. The accessible name and tooltip include the count. A learner- and wordset-specific cookie expires at site midnight and lets the next page render completed tiles before the live summary arrives. Only unfinished slots show a loading sheen. A transient summary failure triggers one bounded retry. A same-day board already confirmed on the page remains readable with its actions disabled during recovery, including when the browser is still waiting to confirm a study sync. Use Retry after the automatic attempt fails. Credit and celebrations come from the live summary. Each group retains the course goal order. On a same-day update that completes a displayed goal, its card shrinks in place, emits a small burst of confetti from the visible compact badge, and then slides into the completed group. A narrow gallery follows the visible badge horizontally when its destination would be offscreen. Manual navigation interrupts that scroll. Other cards hold their original size and position through the burst, then glide into place as the badge moves. The gallery retains the vertical space needed for those positions until the animation ends. One short cue acknowledges the update. Finishing the board plays the lesson mastery chime and sends confetti up from the visible goals once per day. An offscreen board celebration waits until the goals come into view. Reduced motion skips the animation and confetti while preserving the completion announcement.
- Level history reads saved dates in course-scoped batches. Owned lesson IDs use their recorded dates directly. Legacy category aliases use the existing isolation repair and retain the latest date for the shared target.
- Each level offers Learn and focused Practice. Automatic level suggestions set aside targets the learner has studied in this wordset since local midnight. With ten or more remaining words in progress, Practice offers those targets across bounded batches. Smaller sets can include fresh familiar peers. A partly studied Learn lesson carries exact fresh target IDs into the player. A suggested vocabulary round with fewer than five targets fills to five with compatible words from the same level. It adds hard, starred, due, in-progress, and least-recently studied learned words in that order, then uses other compatible new words if needed. The card and launcher share the same planner. If no suitable five-word set exists, the level can offer Practice instead. Guest catalog fallbacks require a starter lesson with at least five words. Practice buttons use the selected words to name and color the activity. Learned-word rounds are green and rounds focused on in-progress words are blue, including rounds that add learned words for reinforcement. A least-recent daily goal uses the learned label when every selected word is mastered. On the level card, nonzero Due for review, Hard and Starred counts open explanations with separate launch controls. Inside Level details, Due for review, Hard and Starred appear as static icon-and-count statistics. The Due, Hard and Starred panels offer rounds of about 12 words, balanced to avoid a small final set. At results, Next Set rechecks the same level and filter and excludes completed sets. The total on the card still covers all matching words. After the level's fresh core work, including Hard, Starred and Gender, its recommendation cycles through its playable games and one bounded Practice session. Each learner and wordset level has its own position across visits and days. The first correct answer in the recommended game or a scored Practice finish advances its signed turn once in the normal progress transaction. Opening the card, retrying an event or playing a different activity leaves that turn available. Review intervals default to 30 days and accept a learner's override for that wordset and level.
- A game suggested on a level opens a loading dialog on tap. The Games page skips lesson thumbnails and uses the signed URL fragment to request the level's words while the game scripts load when jQuery is available. The game adopts that request and shows its first round as soon as it is ready. A retry uses the same level and game.
- Children under 10 see five-star lesson progress. Ages 5–9 also see the same stars on level cards and previews, including all five on completed levels. The PHP renderer `ll_tools_wordset_page_render_progress_stars()` and the browser renderer `buildWordsetCardStarsMarkup()` share the same markup and accessible values. Individual word starring has its own permission.
- For guests and learners aged 10 and up, level and lesson progress bars open a breakdown of learned, in-progress and new words directly below the bar. Both the breakdown and the tooltip put each count before its localized label. A segment displays its icon only when it fits. A level’s main activity buttons show the localized mode name below its icon, followed by available lesson thumbnails, the lesson or word group and a forward arrow. Starred recommendations use up to two images from their selected starred words. If fewer images are available, the button shows fewer previews. The Due, Hard and Starred panels share the same labeled Practice launch control.
- When every tracked word in a nonempty level is learned, its overview turns green and a check precedes its title. Its expanded menu uses the standard white card surface. The bar returns if new words make the level incomplete. The independent `completion_seen` request records which states the learner has seen per site, wordset and level. Existing completions establish a quiet baseline. Only the first observed transition to complete can trigger the celebration, which respects reduced motion. Learner data export and erasure include the receipts.
- Expanding a level shows Quiz modes, previews of the first two available lessons, then Level details and review settings. The previews use the ordinary lesson cards and link to the full level directory. Each quiz shortcut uses its shared icon and localized mode name. The disclosure animates in both directions and opens and closes immediately for learners who prefer reduced motion. `includes/lib/wordset-level-quiz.php` selects eligible words within that level, preferring unseen words and then the least recently studied. Guests get a shuffled selection. Learn requires at least five compatible words and selects up to 10, Practice selects 20, Self Check 50, and Listen includes the full recorded level in bounded batches. Gender uses the stage of the oldest eligible word, up to 10 words at stage 1 or 15 at stages 2 and 3. The main Learn and focused Practice recommendations keep their own selection rules. Level Listen opens the player immediately. With a ready learner summary, its ranked plan can carry the first playable rows from a single lesson. Guests and cold learner summaries use the player’s incremental lesson loader. It starts with a playable page and resumes from its cursor. Practice, Self Check and ranked Listen fetch their next batch while the current one plays. Further hydration stays inside the selected level.
- The level overview reserves room for activities, thumbnails, progress bars and filter counts while they load. The initial HTML and the interactive loading state reserve the last observed number of Due for review, Hard and Starred buttons per level, including zero. Browser cookies scope these layout hints to the signed-in learner and wordset. A returning overview also reserves the last activity slots and space for the completion marker or progress bar. A level with no saved count shows one placeholder on a signed-in visit. The buttons form a group beside the level title when space permits. Browsers with JavaScript disabled display lesson links. `js/wordset-levels.js` owns level browsing, disclosure and navigation history. New level visits start at the top, and Back restores the overview position. The moving disclosure arrow is excluded from scroll anchoring, which is also paused during the slide to keep nearby cards from pulling the viewport. `js/wordset-pages.js` owns the category grid, ranked search, bounded card loading and quiz launches. The expanded level previews use the wordset lesson-card grid, including one card per row on phones. The overview combines the categories in selected levels and passes them to the standard wordset selection bar and quiz planner. Entering or leaving the overview clears the current selection. Browsing a level automatically reveals more lessons near the end of the visible cards. Completed guest Learn and Practice results expose the site's account entry point on the normal wordset and vocabulary lesson routes.
- Prefer ID-only queries, capped launch chunks, pagination, cached/materialized aggregates, and explicit admin batch jobs with progress behavior for operations that intentionally need the whole wordset.
- The wordset's sticky quiz launch bar appears when a lesson or level is selected. Its Select all / Deselect all control applies to the current eligible lesson results or levels.
- Focusing an empty wordset search preserves the current curriculum. The first nonblank query starts an inline global result view. Clearing or going Back restores the previous curriculum view and page limit. Active results keep per-lesson actions and hide the general wordset launches.
- `[ll_ranked_word_list]` is the bounded reference-table path for large ordered collections: query one exact category page (100 words maximum), require the allowlisted numeric `_ll_tools_word_rank` meta, use word ID as the stable tie-breaker, and bulk-collect audio only for that page. Do not replace it with an unbounded `[word_grid]` render.
- Standard video lessons use the existing media URL field. Only a video ID validated by `ll_tools_content_lesson_youtube_id()` can enter the fixed YouTube privacy-enhanced embed. Direct media keep the native player and synchronized transcripts. Only direct videos use the optional HTTP(S) poster image URL. YouTube cues jump on click without an external player API.
- `[ll_content_lesson_index]` is the bounded catalog for article and standard content lessons: scope every query to one visible wordset, optionally match exact repeated legacy category-ID meta, fetch no more than 100 lessons plus one continuation row, and cap numeric pagination at 100 pages. The legacy `[display_prereq_tree]` shim delegates to this surface rather than restoring an all-post prerequisite scan.
- Derived quiz/content cache invalidation separates structure from content. Category identity/order mutations advance the structural epoch; fully resolved word, audio, image, and prompt mutations advance affected category versions and known wordset content epochs. Incomplete scope must advance the unknown component, and any failed narrow epoch write must advance the failsafe so a committed mutation cannot leave an old generation addressable. Read and increment epochs through the direct atomic helpers; do not trust stale persistent-object-cache values.
- Durable wordset category search has a narrower materialization-source contract than quiz content: its generation advances only for published word title/status, current or legacy translation, and direct `wordset`/`word-category` membership changes. Store that generation in the dedicated non-autoloaded per-wordset `ll_tools_wcs_source_epoch_{id}` option; incomplete scope advances the global unknown-source option and a bounded scheduling sweep, while a failed unknown-source write advances the dedicated failsafe. Category labels/parents, audio/transcription/review edits, generic quiz-content epochs, and broad category/wordset cache epochs must not schedule a search materialization rebuild. The public AJAX result key also varies by plugin version, locale, structural category/wordset epochs, this narrow source generation, and the quiz-content epoch so hydrated image/media fields refresh without rebuilding search rows. Category-search payloads use their own structural access signature so an already-open search can query the current generation after a source edit; the shared lazy-card payload signature retains its quiz-content epoch and must still rotate for media/content freshness.
- A database error is not an empty catalog, zero count, or exhausted page. Cacheable builders and maintenance/page cursors must propagate source completeness through term, meta, visibility, default-wordset, sign-mode, prompt, media, and owner-map reads. Publish or advance only when every source is complete; otherwise retain the prior durable generation and retry the same key or cursor.
- Manual category ordering must preserve saved identities without reading every vocabulary lesson. Fetch first-lesson dates only for missing candidate categories through grouped SQL in chunks of 200 IDs; choose the earliest local post date with ID as the tie-breaker and retain its corresponding valid GMT timestamp. A complete saved order needs no lesson-date query. `tests/Integration/WordsetManualOrderingResourceTest.php` covers query bounds, metadata duplicates, date semantics, and failed reads.
- A cold flashcard category is a durable materialization, not an interactive full-category hydration. `includes/lib/flashcard-payload-materializer.php` advances bounded primary-word and prompt-card keyset batches into generation-scoped rows; readers expose only an unlocked, complete generation whose dependency signature still matches. That signature is owned by the table, payload, and builder schemas plus the exact scope/content epochs; an ordinary plugin release must not invalidate completed rows. Any code change that can alter materialized row shape, eligibility, media/presentation values, or stored option rules must explicitly bump `LL_TOOLS_FLASHCARD_PAYLOAD_BUILDER_SCHEMA`. Client-only label precedence using unchanged payload values does not require a rebuild; effective rendered labels and duplicate-label filtering are recalculated in the browser. The bounded recent-release compatibility history may adopt only a completed generation whose signature matches the exact former release-only formula; it must never bypass a schema, scope, visibility, locale, presentation, wordset, or content-epoch mismatch. The public/signed-in page endpoints must return retryable preparation state until a cold generation is complete, never partial quiz data disguised as a complete category. Browser warming retries must also have an overall elapsed deadline; exhaustion clears every loading surface, keeps the popup open, and exposes a translated manual Retry for the unchanged launch.
- Flashcard AJAX accepts the same active public locales as the language switcher, including bundled plugin translations without a WordPress core language pack. Scope resolution and bounded workers use `ll_tools_flashcard_payload_enter_locale()` to preserve the requested locale in scope identity and row generation. Each context uses an isolated Core locale switcher with a constructor-only allowlist extension; returned contexts leave the installed-language list unchanged. Restore the caller's switcher, locale and plugin text domain in `finally`, including across mixed nested locales and switch-entry failures; worker user/lock cleanup must still run if locale restoration throws. Never silently substitute the site's English scope or expand WordPress' installed staff-language list. `FlashcardPayloadMaterializerTest` covers absent-core Spanish, unsupported/planned locale refusal, and exceptional cleanup.
- Main wordset category rows must discard categories already proven ineligible before building content summaries, bulk-prime the exact candidate term, lesson, and wrong-answer-owner sets, and trust the exact membership established by flat `word-category` queries instead of re-querying each candidate word. Preserve the bounded initial-card/lazy-card split. If a concurrent structural generation change invalidates an authenticated lazy-card payload, rebuild its old lazy-shell identities from current authorized card data only for the same logged-in payload owner, preserving tombstone cursor positions and deferring newly added cards until reload; a current category/content source that is not provably complete returns retryable HTTP 503 without consuming the cursor, while guests, cross-user tokens, and revoked managers remain fail-closed.
- The browser still needs the complete category registry for selection, sorting, search placeholders, and launch configuration, but that registry must be sparse: omit values supplied by the JavaScript normalizer or top-level wordset context. Lazy category shells are ordered `{type, id}` references into that registry; do not duplicate category rows in the shell list. Content-lesson shells retain their bounded title/excerpt/media metadata because unloaded-content search uses it.
- Logged-in broad or filtered multi-category wordset launches use `ll_user_study_selection_launch_plan`: resolve exact progress criteria against the cached ID-only category aggregate and, on success, preserve every matching word ID in balanced, category-aware transport chunks. Progress-table Select all launches with more than one transport chunk send their already-resolved canonical word IDs back as one scalar exact-candidate field (not one form variable per ID); the server intersects that scope with current renderable wordset/category membership without reapplying a progress filter. Each chunk remains capped at 30 word IDs and eight categories (15 and three preferred by default). A sparse match set that cannot be partitioned into five-word rounds even at the eight-category hard cap must return the typed fail-closed planning error instead of an incomplete plan. The browser hydrates media only for the current chunk, verifies that candidate hydration covers the planned IDs, and hands those verified rows directly to the flashcard runtime. Candidate reads must propagate the source-completeness flag: a database, visibility, configuration, or presentation read that is not provably complete returns typed HTTP 503 and is never cached or disguised as a successful empty/partial batch. Candidate option pools scan only a bounded raw window but apply the canonical quiz-eligibility projection before consuming the option limit; if that fast window still underfills, read at most 12 useful same-scope rows from a completed durable payload generation and return typed `option_pool_materializing` warming state until it is ready, without exposing or draining a cursor. A bounded handoff with fewer than two effective same-category option identities must fail atomically before quiz setup unless every target supplies a usable text wrong-answer fallback. Practice, Listen, and Self Check treat valid chunks as one logical session: they request and append the next chunk serially before results, preserve cumulative state plus full logical progress, and emit results plus mode completion only after the final chunk. Gender likewise owns one logical selection, but Level 1 pauses at results without completing the logical session while Levels 2/3 continue automatically; only the exhausted selection emits completion. Learning alone retains a results-stage Next action between deliberately separate pedagogical sets. The runtime must not issue a second AJAX fetch for the same chunk. Every selection/continuation candidate request has the configured bounded deadline; retryable `cache_warming` and `option_pool_materializing` responses may retain the existing loader across a bounded, `Retry-After`-aware loop, while timeouts, parser/network failures, and HTTP 408/425/500/502/503/504 receive at most two non-overlapping exponential-backoff retries. Both loops run only while that launch remains current. Closing, replacing, or switching mode must generation-invalidate queued and in-flight continuation work and stop retries immediately; exhausting the bound or receiving a deterministic failure must close the loader and expose Retry for the unchanged launch. Continuation errors use a plugin-owned neutral result state that hides in-round progress/mode controls and never claims that a transient failure means no content exists. Never hydrate every selected category at once or resume the former full-category payload drain.
- The first complete daily overview sets each learner's goals for that wordset and site-local date. When new words are available, Learn follows Due and offers up to 12 distinct targets in curriculum order. Leaving Learn partway through preserves the remaining targets. A daily Learn batch of one to three new words credits each after three first-try correct answers. Same-day relaunches restore its clean answers. Familiar review questions update ordinary study history without earning Learn credit. Other Learning sessions retain credit for a completed introduction or a correct answer. Practice and Gender goals credit correct answers in their respective modes. The In progress goal includes Hard words. While its goal is open and below 50, newly eligible words join on refresh. Completed goals move to the end of the row and stay complete for the day.
- Progress-table Select all launch orchestration is single-flight from exact-ID acquisition through plan, candidate hydration, and flashcard commit. A complete filtered analytics page owns the exact filtered-ID snapshot when its returned ID count equals its authoritative total and its filter/visibility/category signature matches; reuse that snapshot instead of issuing a duplicate ID request, but invalidate it on every analytics refresh and progress/star mutation. The click must synchronously open the flashcard popup and visible loader before scheduling any network work, and the same launch-UI owner must stay active through exact-ID resolution, planning, hydration, and widget commit; do not reopen the modal between stages. Disable conflicting launch, Select all, and clear controls while it owns the selection; after a filter/scope change or explicit popup dismissal, actively abort whichever ID, plan, or hydration request is current and token-fence every callback and retry; keep an inline live loading state until commit; and expose an inline Retry bound to the unchanged launch specification after a fetch, planning, or hydration failure. Normal analytics refreshes are also single-flight: a newer request obligation token-invalidates the active response, merges loading/silence requirements into exactly one trailing refresh, and must settle every inherited loading indicator even when that trailing request fails. For an all-filtered snapshot of at least 1,000 words, exact-ID acquisition, planning, and initial current-chunk hydration each use three times the configured base request deadline, capped at 120 seconds; smaller selections and all later continuation/repeat hydration retain the base deadline, and every launch remains dismissible and stale-fenced. Only the explicit `selection_ids_only=1&include_words=0&include_word_ids=1` launch scope may use the reduced analytics contract: it validates submitted categories through the cached renderable membership map and returns immediately after projected progress filtering, while membership/progress query failures remain retryable errors. It must not rebuild full category cards/previews, media or gender aggregates, category metrics, or daily activity; the legacy `include_words=0&include_word_ids=1` contract remains unchanged. ID-only analytics and planner filters read starred IDs directly; they must not invoke saved-category repair merely to read that list. The exact-candidate launch planner reuses the membership map and hydrates only the effective presentation metadata Learning needs. The Progress render and normal analytics path also prime one schema/wordset/structural-content-epoch-keyed aggregate of those user-invariant effective presentation fields; routine releases and different users must reuse it. Learning planning reads and version-checks that aggregate once, resolves only missing/stale categories, and never repeats count/aspect resolution across every category in a warm large-wordset launch. The authoritative processed-category cache key and the aggregate must share request-snapshotted category/aspect versions so concurrent invalidation cannot relabel an older row as current; optional aggregate writes fail open for the already-resolved launch, while source/version reads remain fail-closed.
- Progress summary pills and Select remain usable while the initial analytics/counts are pending; keep unknown counts masked and resolve exact launch IDs independently of table loading. Full analytics must reuse the effective prompt/option types from its authoritative category catalog for gender eligibility instead of recounting every category a second time. `UserStudyAnalyticsTest` and `wordset-page-progress-loading.spec.js` guard these contracts.
- Course summaries and Progress word pages share a request timeout. If the initial
  metrics fail, selecting a Progress or Recent sort retries the summary. Reject
  missing rows and mismatched offsets before changing the table. A failed page
  pauses automatic loading until Retry or Load more requests the same offset,
  preserving the mounted rows and scroll position. A level retry clears the
  error immediately and ignores duplicate taps while the request is active.
- Large exact Progress selections use that bounded planner for Learn, Practice, Listen, Gender, and Self Check alike. Hydrate only the first capped chunk at startup; Practice, Listen, and Self Check continue inside one pre-results logical session, Learn advances through results between bounded pedagogical sets, and Gender pauses only for Level 1 checkpoints while Levels 2/3 continue automatically.
- Every wordset-page flashcard entry point shares one launch owner and token. Starting a replacement or closing the popup aborts the tracked request, fences every retry, callback, UI mutation, and commit, settles Repeat/Continue and bounded-continuation guards, and allows only the newest launch to alter session state.
- The flashcard round header follows the choices on screen. Practice keeps the previous caption through a bounded append while the previous pictures are mounted, clears the heading while reserving its space as the next question prepares, and shows its target category when the new choices mount. The mounted heading is preserved across a media retry. Learning questions also hide the label when their choices span categories, while introductions retain it. Progress and starred criteria labels remain session and results metadata and may serve as a fallback when no concrete round category is available.
- Bounded Learning launches use presentation- and aspect-compatible chunks of 8-15 words across at most eight categories. An unfiltered launch of an entire single category can use one chunk of 5–7 eligible target words. Daily Learn groups its outstanding targets by compatible presentation. For one to three targets, introduce them together and interleave familiar questions from their lessons, filling to four words when possible. Prefer mastered words and then previously studied ones. Omit a singleton without a second choice. Only target IDs count toward logical totals or resume progress. Keep exact target IDs distinct from compatible filler IDs, allocate shared filler identities across all compatibility groups so an earlier flexible group cannot starve a constrained group, never expand a bounded Learning launch by hydrating complete categories or rebuilding against broader cached rows, and fail closed when a compatible minimum chunk cannot be formed. Daily Learn advances through compatible batches before results. Ordinary Learning advances through the results-screen Next action.
- Fresh Learning selections prefer unseen or least recently studied targets using the current learner's `last_seen_at`, including exact Progress selections and all progress criteria. Apply recency before bounded chunk formation and across compatibility groups so a recently studied set follows remaining sets. Keep every selected target, compatibility/category caps and filler guarantees intact; small selections may require repetition. Loaded client Learning sets use `progress_last_seen_at` and update cached recency on answers, without rebuilding an in-progress set or its Next sequence. `UserStudyAnalyticsTest` and `learning-set-rotation.spec.js` own the rotation regressions.
- Metric-dependent saved main-category sorts (`progress-*` and `recent-*`) must not trigger full-wordset metric hydration while analytics is deferred. Keep the bounded initial cards and lazy offsets in canonical/default order, preserve the saved sort key for the browser, and reorder only after the summary-only per-category analytics aggregate arrives.
- Settings routes should enqueue only the runtime they use: plain settings tools and the hub skip the main wordset-page monolith and locale sorter; `study`, `editor`, and `recorder-queues` retain them; `advanced` retains its dedicated manager/media/autocomplete assets and locale sorter; confetti remains main/progress-only. The settings hub reads only the stored values displayed in its Advanced summary card; category-ordering catalogs, font discovery, and answer-option preview sampling belong exclusively to the opened Advanced tool.
- Frontend Advanced settings and the legacy wordset taxonomy form share `ll_tools_wordset_save_category_ordering_settings()`. Treat ordering mode, manual order, and prerequisite map as one section: validate the submitted category registry and cycle-free graph before writing, verify each meta write, and restore the section snapshot on a failed write. Unrelated settings still save and must produce a partial-success warning when this section is rejected or restored.
- Recorder category overviews use the same bounded compact summary pipeline in both the manager and `[audio_recording_interface]`: hydrate authenticated batches through `ll_tools_recorder_queue_summaries` (six categories by default, twenty maximum), and remove categories whose completed summary has no queued work. The manager's normal visible overview always selects one assigned recorder and uses this stream; there is no separate synchronous or numbered category-overview path. Hidden overview retains recorder-level paging, and focused-category plus focused-hidden item views retain their bounded item paging. A summary retains only two preview identities, but its canonical word/image, legacy missing-audio, and prompt-card sources keep separate cumulative cursors and counts until every bounded scan genuinely exhausts; publish only the resulting exact total and never expose a lower-bound `3+` card. The manager may reuse complete cached summaries and a complete scope manifest during its PHP render, but it performs no cold summary refresh there. An unchanged manifest renders its known-positive cards immediately in canonical order and requires no summary AJAX; one stale category stays bounded to one requested batch while the remaining manifest entries remain reusable. Each AJAX batch computes one complete-catalog manifest scope/generation and reuses it for cache reads, merges, and the response. The optional aggregate stores the exact item count, two preview items, and missing item/type identities for the deduplicated recordings-remaining total. In the manager stream, cold unknown identities render only a bounded set of neutral, identity-free shimmer shells, with source identities retained in hidden lightweight markers until exact summaries resolve them. Never expose a category name on an unknown manager shell that may disappear and allow a different identity to occupy its grid position. Unresolved work starts with one three-category AJAX request, then continuously advances one serial six-category batch while the dedicated end sentinel remains in or just below the viewport. There is never more than one request in flight, and moving away from the end pauses before the next batch. Normal operation has no visible loaded-count copy or Load more control. Select untouched categories before retrying pending scans, use a bounded request timeout and short retry delay, and clear `aria-busy` with an explicit error-only Retry control on timeout, incomplete catalogs, or unclassified responses. The recording shortcode renders all catalog categories as fixed-footprint native links: reuse exact-positive manifest entries during PHP render, omit exact-empty entries, and leave only stale or missing summaries as named links with a count and preview sheen. Assignment/config changes enqueue a bounded resumable full-cache warmup; a cache-schema upgrade schedules the same bounded work for existing recorder configurations in resumable user batches; a recording mutation queues a refresh only for its affected category. Keep cache warming outside the page render so the first HTML response never starts an unbounded wordset scan. The stream generation keys the ordered category identities. The manifest belongs to the recorder, access level, wordset, filters and locale so unchanged, individually validated entries survive catalog reordering. Ordinary word/audio/image/prompt or recorder-hidden changes invalidate only affected entries and must not restart or discard the rest of an otherwise valid bounded stream; true category identity/order/scope changes still reload it. The no-category shortcode route is an overview only: it must not hydrate or select a focused queue, render progress, or open New Word automatically. Its category cards navigate to dedicated `ll_record_category` pages, whose hidden active-category state supports bounded continuation and whose back link returns to the overview; do not restore the legacy visible category dropdown or in-place switching. An incomplete initial category catalog is not an authoritative empty queue: do not emit a generation or empty-state conclusion, render an explicit retry, and permit only bounded automatic retries before requiring user action. Focused-category and hidden queue item views stay paged; do not replace any of these surfaces with full-queue hydration.
- Focused recorder pages apply limits after recording eligibility across canonical word/image candidates, legacy missing-audio rows, and prompt cards in that order. Raw scans must be query-budgeted and resumable, and later pages plus same-page continuations must carry the prior keyset/offset instead of rescanning the source prefix. The site-wide legacy missing-audio option has no collision-safe wordset identity, so wordset-isolated queues must ignore it entirely without hydrating it; canonical word/image/prompt sources remain authoritative. Isolation-disabled sites retain the legacy global fallback. Isolated cursor contexts carry the disabled-source mode so tokens issued before this invariant rebase instead of retaining legacy page rows, while non-isolated cursor contexts stay compatible. Browser-visible cursors are short-lived HMAC tokens bound to the viewer, target recorder, wordset, category, filters, requested page, page size, and structural/recording-type epochs; never accept raw candidate IDs or offsets from request data. Both token segments must use canonical unpadded Base64URL so padding-bit aliases are rejected even when they decode to the same bytes. Do not bind cursors to ordinary audio or hide mutations: recorders consume and hide items between lazy batches, so the stable raw cursor must survive those expected eligibility changes. An invalid, expired, tampered, or context-mismatched supplied token must explicitly rebase to page one with `cursor_rebased` and `reset_queue`; never fall back to mutable numeric offsets. An empty bounded batch with `has_more` remains continuable (with repeat-token protection), and nonincremental same-page navigation must carry cumulative `page_items` so earlier legacy or prompt rows do not disappear. Never advertise `has_more` when a signed token cannot be produced: keep the bounded items, terminate automatic continuation, and expose `continuation_unavailable` for explicit recovery. Client continuation requests are category-generation scoped; a late response from a previously selected category must be discarded without mutating the new queue or pagination. Compact summaries must request the queue image's attachment or featured-image size before its linked word image or raw URL, reject unrenderable rows before filling preview slots, and remain incomplete while a bounded refill could still find useful work.
- The shortcode overview observes every unresolved visible shell, not only the first catalog entry: jumping down the grid must hydrate nearby categories even when earlier shells remain offscreen. Prefer untouched nearby work before retries, exclude hidden/zero-layout shells from automatic continuation, and keep one request in flight. The deadline covers the JSON body as well as response headers; validate requested-slug classification and card identity before replacing native links. Stale or incomplete catalogs require an explicit reload Retry. Apply visibility/selector updates once per response and preserve keyboard focus.
- Recorder word eligibility prepares the category/filter context once per bounded scan, but categories without explicit desired types still resolve each word's sibling-category union. Bulk-remap the already-known single-wordset category IDs, validate owner/origin reads, and skip a second remap only after the first is complete; retain legacy fallback/error semantics and prime category versions before label ordering. Candidate image-to-word lookup preserves direct/origin links before attachment-linked words before valid plain-thumbnail fallbacks; execute the expensive fallback joins only for unresolved candidate attachments. Never substitute a wordset-wide reverse map or weaken incomplete-source checks for this optimization.
- Recorder prompt-card source pages commit `raw_offset` and `eligible_seen` only after the post batch, term scope, reference/meta/attachment reads, visibility, and prompt hints are complete. Incomplete work remains retryable and cannot become a final summary.
- Recorder queue scans reuse `ll_tools_wordset_page_prepare_recorder_queue_category_word_eligibility()` for each bounded category batch, bulk-prime owner/source mappings and category versions, and resolve direct image/origin links before attachment fallback queries. The recording shortcode prioritizes visible unresolved overview shells after scroll jumps while retaining bounded retries and native links. Guards: `WordsetRecorderQueueOverviewResourceTest`, `AudioRecordingShortcodeHelpersTest`, and `audio-recorder-category-switch.spec.js`.
- Recorder queue summary caches use each word-category's canonical cache version plus category-local recorder-hidden state, recording-type taxonomy changes, global desired-recording defaults, the recorder's effective `manage_options` private-category bypass, and a dedicated wordless-image eligibility epoch for category ownership, isolation source, visibility, access and deletion. A hide or unhide mutation must invalidate only the summaries and scope-manifest entries whose classified category can contain that candidate; do not place one whole-recorder hidden-list hash in every categorized summary signature. User-scoped catalog, category-map, scope-manifest, and completed-summary identities must all separate the capability branch so an admin-to-recorder demotion cannot retain private category names, counts, or previews. Wordless images inherit the recording-type union of every user-visible, wordset-scoped sibling category, so sibling owner/source/privacy/access mutations and category deletion must invalidate a target summary even when the target category's own version is unchanged. Word, image, prompt-card, audio, hidden-candidate, and recording-type relationship mutations otherwise bump only their affected category versions or manifest entries; the virtual uncategorized summary conservatively retains the broader plugin epochs because it has no category identity. A matching completed summary and unchanged manifest entry stay reusable for their retention TTL (thirty days by default), without an age-only five-minute rebuild. The compact structural category catalog keeps its separate structure key.
- Expired database transients are reclaimed only by the hourly LL Tools maintenance job in `includes/lib/expired-transient-maintenance.php`: with an external object cache it skips general cache-transient rows but still scans the direct atomic guard rows that LL Tools writes to `wp_options`; otherwise it uses the full exact LL-owned cache/rate-limit prefix allowlist. Each pass selects at most 200 timeout rows after a five-minute grace period and conditionally deletes the exact timeout/value pair only while the selected timeout remains expired. Direct lease rows must also carry an embedded expiry older than the grace cutoff so cleanup cannot erase a lease between takeover and timeout refresh. A saturated/time-limited pass schedules one coalesced continuation. Do not broaden this into a global transient purge, persistent `ll_tools_*` options/jobs, request-path cleanup, or unbounded batches.

# Entry points and runtime flow
- `language-learner-tools.php`
  - Defines `LL_TOOLS_BASE_URL`, `LL_TOOLS_BASE_PATH`, `LL_TOOLS_MAIN_FILE`, `LL_TOOLS_MIN_WORDS_PER_QUIZ`.
  - Registers GitHub update checker (`main` only accepts packaged GitHub release assets; `dev` stays branch-based).
  - Keep the bundled factory, checker, readme parser and Parsedown isolated under `LLTools\PluginUpdateChecker` on vendor refreshes. `PluginUpdateUiTest` checks coexistence with a second checker and PHP 8.4 accepts explicit nullable update parameters.
  - Activation adds `view_ll_tools`, seeds default wordset and recording page via transients.
  - Registers `/embed/<category>` rewrite + query var + template_include hook.
- `includes/bootstrap.php`
  - Loads all CPTs, taxonomies, roles, admin tools, pages, shortcodes, API wrappers, utilities, and vendor update checker.
  - Also loads shared quiz/data helpers like `includes/lib/flashcard-payload-materializer.php`, `includes/lib/word-option-rules.php`, `includes/lib/internal-review-notes.php`, `includes/lib/learner-registration-settings.php`, `includes/lib/expired-transient-maintenance.php`, `includes/lib/public-ajax-resource-guards.php`, `includes/lib/wordset-category-search-index.php`, `includes/user-progress.php`, `includes/privacy.php`, `includes/login-window.php`, and `includes/teacher-classes.php`.
  - Loads `includes/api/automation-rest.php` directly; that controller loads `includes/api/word-metadata-plan-rest.php` for durable word-metadata plan job storage, processing, status, discard, and result helpers.
  - `includes/lib/mutation-job-state.php` owns connection-bound database locks, uncached durable state reads, and fenced checkpoints. Import and metadata-plan processors acquire the canonical job lock before loading state and keep it through the final checkpoint. An uncertain in-progress step requires recovery rather than automatic replay. See `tests/Integration/MutationJobReliabilityTest.php`.
  - [Family profiles](docs/FAMILY_PROFILES.md) extend the shared account menu. Profile creation and switching preserve separate learner accounts as well as the original parent's native session and expiry.
  - Recording metadata writers load `includes/lib/recording-metadata.php` transitively. Its reentrant per-recording lock covers transcription fields and review state across the frontend review tool, existing editor/admin helpers, imports and sync. Conditional metadata SQL and verified readback retain that boundary after connection loss and support nontransactional metadata storage. Keep logical multi-field review changes within `ll_tools_recording_write_run()`.
  - Recording metadata snapshots keep both the connection-decoded `meta_value` for WordPress cache/readback semantics and `HEX(meta_value)` for the exact stored bytes. Update/delete conditions must compare the captured row identity and physical bytes through `UNHEX()` while retaining the connection/lock fence; a connection charset can differ from the column charset, so encoding the decoded PHP value cannot recover the storage preimage. Outer admission, field reads, and refreshed snapshots must preserve the same shape; an absent byte snapshot must fail closed. `tests/Integration/RecordingMetadataWriteTest.php` covers this boundary.
- `includes/assets.php`
  - `ll_enqueue_asset_by_timestamp()` enqueues local JS/CSS with `filemtime` versioning.
  - Public enqueue provides shared base LL Tools styles; feature-specific libraries (jQuery UI autocomplete, canvas-confetti) are enqueued on demand by the features that use them.
  - Non-admin style lives in `css/non-admin-style.css`.
- `includes/pages/quiz-pages.php`
  - Registers the generated `ll_quiz_page` CPT and creates one `/quiz/<category>` record per `word-category` (meta `_ll_tools_word_category_id`).
  - Migrates legacy generated WP Page children into the CPT, keeps legacy records discoverable during migration, and hides any remaining generated Page records from the normal Pages admin list.
  - Syncs on category/content changes; daily and on file mtime change; manual cleanup in admin.
  - Uses `templates/quiz-page-template.php` and `js/quiz-pages.js`; popup and iframe fallbacks keep dialog semantics, focus containment/restoration, translated loading/failure/timeout states, and retry/direct-open recovery. `LLToolsQuizIframe.attach(wrapper, { url })` shares iframe state and disposable readiness watchers with activity-first vocabulary lessons; replace the iframe node for a changed activity URL and destroy its controller before removal.
  - A top-level full-screen quiz portals `#ll-tools-flashcard-popup` to `document.body` before dialog activation so wordset/theme descendants, compact-layout variables, and transformed ancestors cannot restyle or scale it. True embed/iframe runtimes stay inside `#ll-tools-flashcard-container` so their bounded viewport-fit variables remain in scope. Preserve focus trapping, background isolation, and opener restoration in both placements.
  - On phones, fullscreen Practice fits the answer grid against the space below the header and the actual wrapped caption heights. Drop distractors before reducing picture size, retain the target, and use the compact side-by-side header in short landscape viewports. The two-column portrait grid applies only while picture answers are present. Gender fits its labels together on reveal and resize.
  - The quiz/game viewport zoom guard is an intentional mobile child-UX policy: accidental pinch/double-tap zoom during quizzes is prevented because young learners commonly cannot recover the layout. Preserve it unless product requirements explicitly change; accessibility work should improve semantics, keyboard/focus behavior, reduced motion, and recovery without silently removing this guard.
- `includes/pages/embed-page.php`
  - Minimal page for iframes; noindex; uses `[flashcard_widget]`.
  - Accepts `?wordset=<slug>` and `?mode=practice|learning|listening|gender|self-check`.
  - Posts `ll-embed-ready` to parent when initialized.
- `includes/pages/recording-page.php`
  - Ensures a default recording page with `[audio_recording_interface]`.
  - Uses shared shortcode-page admin helpers for notices, settings-row actions, and AJAX recreation.
  - Redirects `audio_recorder` users on login to the default recording page or a per-user page override.
- `includes/pages/editor-hub-page.php`
  - Ensures a default Editor Hub page with `[editor_hub]`.
  - Uses shared shortcode-page admin helpers for notices, settings-row actions, and AJAX recreation.
  - Redirects `ll_tools_editor` users on login to the default Editor Hub page.
- `includes/pages/site-tools-page.php`
  - Ensures a default Site Tools page with `[ll_site_tools]`.
  - Uses shared shortcode-page admin helpers for notices, settings-row actions, and AJAX recreation.
  - Provides a front-end home for selected sitewide settings, managed shortcode pages, plugin-update controls, privacy retention, and maintenance actions that previously lived only in wp-admin.
  - The Activity Report view at `ll_site_tools_view=activity` requires `view_ll_tools`, `manage_options`, and the existing Learner Progress capability. Its shared report query orders signed-in learners by 30-day rounds before pagination, breaking ties by latest round and then name and ID. It reads aggregate guest IP counts from `includes/guest-activity.php` on the same screen. Activity Report responses use private, no-store headers.
  - Guest activity starts with valid quiz rounds or listening activity in the online progress tracker. The guest endpoint stores one site-keyed address hash per UTC date using the web server's peer address. Reads cover at most 30 UTC dates, and scheduled cleanup removes older rows in bounded batches even when collection is disabled.
  - Guest activity starts with valid quiz rounds or listening activity in the online progress tracker. One deadline covers the request, response parsing, and one stale-nonce refresh. The successful-day marker is separate from cooldowns. The guest endpoint stores one site-keyed address hash per UTC date. Reports cover at most 30 UTC dates.
- `includes/lib/ai-crawler-support.php`
  - Serves generated `/llms.txt`, `/ll-tools/*.md`, and `/ll-tools/index.jsonld` exports for anonymous public AI-crawler discovery.
  - Exports must stay bounded and filter through explicit anonymous wordset/category visibility checks; canonical HTML pages remain the source of record.
  - GET export bodies use route-level object/transient caching; HEAD requests remain header-only and must not build cold export bodies.
  - Cold anonymous export builds use atomic per-client admission and an exact-key lease. Source, generation, readiness, and lease failures return retryable non-cacheable errors; only complete bodies publish under the captured generation. Unicode browse candidates use exact generic/Turkic initial rows in the existing dictionary lookup table. A bounded background backfill must complete before those rows are authoritative; public requests never replace a missing projection with a title scan.
- `includes/lib/public-ajax-resource-guards.php`
  - Provides atomic fixed-window counters, expiring per-client leases, exact-owner release, and bounded cache-wait polling for anonymous cache-miss admission.
- `includes/lib/schema-maintenance.php`
  - Centralizes schema-upgrade request admission, coalesced WP-Cron repair scheduling, and exact-owner installer leases. Public pages, REST, and public AJAX may schedule repair but never run schema DDL.
- `includes/lib/media-proxy.php`
  - Signed image proxy (`lltools-img`, `lltools-size`, `lltools-sig`) to hide filenames.
  - Missing local files may use only validated public HTTP(S) fallback URLs. Remote bytes stream into a size-bounded temporary file, must validate as an allowed raster image, and publish through an exact-owner per-key lease into the uploads cache. Fresh disk hits avoid origin work; contention waits briefly for the owner, then serves validated stale data no older than 14 days or redirects to the safe origin. Origin failures back off for five minutes. Each attachment/size bucket keeps at most four cached images and 32 MB by default, attachment deletion removes all deterministic shards for that attachment, and daily maintenance advances through the 65,536 attachment/size shards in bounded one-minute continuations with native seeks capped at 1,024 entries. Open cache handles protect Windows readers across atomic replacement, and fallback response cache headers never outlive the server freshness TTL.

# Direct bootstrap include index

This list mirrors plugin-owned direct includes in `includes/bootstrap.php` in
load order. Update it with bootstrap changes; the maintenance source-contract
test compares this block against the file. The external plugin-update-checker
vendor include is documented in the directory map instead of this plugin-owned
module list.

<!-- bootstrap-include-index:start -->
- includes/assets.php
- includes/lib/php-compat.php
- includes/lib/learner-registration-settings.php
- includes/lib/mutation-job-state.php
- includes/lib/schema-maintenance.php
- includes/lib/static-cache-maintenance.php
- includes/lib/expired-transient-maintenance.php
- includes/lib/public-ajax-resource-guards.php
- includes/lib/wordset-category-search-index.php
- includes/lib/wordset-category-search-incremental.php
- includes/lib/wordset-category-search-worker.php
- includes/lib/public-aggregate-worker.php
- includes/lib/sort.php
- includes/lib/text-display.php
- includes/lib/zazaki-alphabet.php
- includes/lib/entity-translations.php
- includes/lib/wordset-language-settings.php
- includes/lib/ipa-keyboard-inventory.php
- includes/lib/webp-optimizer-summary.php
- includes/lib/word-translations.php
- includes/lib/audio-originals.php
- includes/lib/audio-file-analysis.php
- includes/lib/custom-stt-endpoint.php
- includes/lib/internal-review-notes.php
- includes/lib/interlinear.php
- includes/lib/site-sync.php
- includes/template-loader.php
- includes/teacher-classes.php
- includes/login-window.php
- includes/lib/family-profile-avatars.php
- includes/family-profiles.php
- includes/lib/family-registration.php
- includes/lib/family-registration-ui.php
- includes/lib/child-profile-content.php
- includes/family-profile-switch.php
- includes/family-profiles-ui.php
- includes/lib/family-points.php
- includes/family-points-ui.php
- includes/lib/media-proxy.php
- includes/lib/image-aspect.php
- includes/lib/image-animation.php
- includes/lib/word-option-rules.php
- includes/lib/image-hash.php
- includes/lib/image-match-index.php
- includes/flashcard-shell.php
- includes/post-types/words-post-type.php
- includes/post-types/dictionary-entry-post-type.php
- includes/post-types/word-image-post-type.php
- includes/post-types/word-audio-post-type.php
- includes/post-types/prompt-card-post-type.php
- includes/post-types/vocab-lesson-post-type.php
- includes/post-types/content-lesson-post-type.php
- includes/lib/dictionary-sources.php
- includes/lib/dictionary-static-cache.php
- includes/lib/public-static-cache.php
- includes/lib/dictionary-search-index.php
- includes/lib/dictionary-browser.php
- includes/lib/dictionary-snapshot.php
- includes/taxonomies/word-category-taxonomy.php
- includes/taxonomies/wordset-taxonomy.php
- includes/lib/wordset-curriculum.php
- includes/lib/wordset-level-labels.php
- includes/lib/wordset-level-completion.php
- includes/lib/wordset-level-page.php
- includes/lib/wordset-level-progress.php
- includes/lib/wordset-level-quiz.php
- includes/taxonomies/language-taxonomy.php
- includes/taxonomies/part-of-speech-taxonomy.php
- includes/taxonomies/recording-type-taxonomy.php
- includes/wordset-isolation.php
- includes/wordset-templates.php
- includes/lib/flashcard-payload-materializer.php
- includes/lib/quiz-sampling.php
- includes/user-roles/wordset-manager.php
- includes/user-roles/ll-tools-editor.php
- includes/user-roles/learner-role.php
- includes/user-roles/audio-recorder-role.php
- includes/user-roles/teacher-role.php
- includes/admin/uploads/upload-scope.php
- includes/admin/uploads/audio-upload-form.php
- includes/admin/uploads/image-upload-form.php
- includes/lib/context-review.php
- includes/lib/review-day-cache.php
- includes/lib/self-check-reference.php
- includes/user-progress.php
- includes/content-lesson-progress.php
- includes/user-study.php
- includes/user-progress-report-data.php
- includes/lms/credential-store.php
- includes/lms/assignments.php
- includes/lms/grade-delivery.php
- includes/lms/assignment-experience.php
- includes/lms/lti.php
- includes/lms/lti-accounts.php
- includes/lms/google-classroom.php
- includes/offline-app-sync.php
- includes/guest-activity.php
- includes/privacy.php
- includes/admin/privacy-cleanup-health.php
- includes/admin/example-sentence-migration.php
- includes/admin/api/deepl-api.php
- includes/admin/api/assemblyai-api.php
- includes/api/automation-rest.php
- includes/api/lms-rest.php
- includes/admin/word-option-rules-admin.php
- includes/admin/audio-processor-admin.php
- includes/admin/admin-dashboard-menu.php
- includes/admin/missing-audio-admin-page.php
- includes/admin/audio-image-matcher.php
- includes/admin/settings.php
- includes/admin/zipa-settings.php
- includes/admin/login-blocks-admin.php
- includes/admin/recording-types-admin.php
- includes/admin/metabox-word-audio-parent.php
- includes/admin/bulk-translation-admin.php
- includes/admin/bulk-word-import-admin.php
- includes/admin/prompt-audio-import-admin.php
- includes/admin/dictionary-import-admin.php
- includes/admin/dictionary-sources-admin.php
- includes/admin/export-import.php
- includes/admin/offline-app-export.php
- includes/admin/category-video-export.php
- includes/admin/user-progress-report.php
- includes/admin/teacher-classes-page.php
- includes/admin/google-classroom-integration.php
- includes/admin/lti-integration.php
- includes/admin/word-images-fixer.php
- includes/admin/ipa-keyboard-admin.php
- includes/admin/image-aspect-normalizer-admin.php
- includes/admin/image-webp-optimizer-admin.php
- includes/admin/orphan-media-admin.php
- includes/admin/split-word-admin.php
- includes/admin/duplicate-category-words-admin.php
- includes/admin/site-sync-admin.php
- includes/migrations/legacy-content-lessons.php
- includes/cli/cli-support.php
- includes/cli/class-ll-tools-cli-command.php
- includes/pages/quiz-pages.php
- includes/pages/vocab-lesson-pages.php
- includes/pages/content-lesson-pages.php
- includes/pages/wordset-games.php
- includes/pages/game-learning.php
- includes/pages/listening-games.php
- includes/lib/zipa-settings.php
- includes/lib/zipa-matcher.php
- includes/pages/wordset-zipa-games.php
- includes/pages/wordset-busy-pictures.php
- includes/pages/picture-parts.php
- includes/pages/wordset-gender-game.php
- includes/pages/wordset-game-demos.php
- includes/pages/wordset-pages.php
- includes/pages/wordset-editor.php
- includes/pages/wordset-transcription-review.php
- includes/lib/wordset-level-daily-transcription.php
- includes/pages/default-shortcode-page-helper.php
- includes/pages/recording-page.php
- includes/pages/editor-hub-page.php
- includes/pages/dictionary-page.php
- includes/pages/site-tools-page.php
- includes/lib/ai-crawler-support.php
- includes/shortcodes/flashcard-widget.php
- includes/shortcodes/word-audio-shortcode.php
- includes/shortcodes/interlinear-shortcode.php
- includes/shortcodes/semantic-mark-shortcode.php
- includes/shortcodes/content-lesson-index-shortcode.php
- includes/shortcodes/word-grid-shortcode.php
- includes/shortcodes/ranked-word-list-shortcode.php
- includes/shortcodes/editor-hub-shortcode.php
- includes/shortcodes/image-copyright-grid-shortcode.php
- includes/shortcodes/audio-credit-grid-shortcode.php
- includes/shortcodes/quiz-pages-shortcodes.php
- includes/shortcodes/audio-recording-shortcode.php
- includes/lib/recording-history.php
- includes/lib/voice-review.php
- includes/lib/voice-review-replace.php
- includes/admin/voice-review-archive.php
- includes/pages/voice-review.php
- includes/shortcodes/language-switcher-shortcode.php
- includes/shortcodes/wordset-page-shortcode.php
- includes/shortcodes/wordset-buttons-shortcode.php
- includes/shortcodes/dictionary-shortcode.php
- includes/shortcodes/source-glossary.php
- includes/shortcodes/site-tools-shortcode.php
- includes/i18n/language-switcher.php
<!-- bootstrap-include-index:end -->

# Directory map (top level)
```
language-learner-tools.php    # Bootstrap, constants, updates, /embed rewrite
includes/
  assets.php                  # Versioned enqueue helper + public assets
  bootstrap.php               # Central includes
  flashcard-shell.php         # Shared flashcard overlay shell/results/repeat-button renderer
  offline-app-sync.php        # REST/manifest sync support for offline exports
  guest-activity.php          # Guest study address counts and retention
  privacy.php                 # Progress privacy controls, exporter/eraser hooks, policy text, retention cleanup
  template-loader.php         # Theme override resolver
  teacher-classes.php         # Teacher class helpers, frontend actions, class membership
  login-window.php            # Frontend login/signup window support
  legacy-content-lesson-contracts.php # Stable legacy source/category/default-wordset migration contract
  user-progress.php           # Progress writes, analytics, launch planning and AJAX coordination
  user-progress-schema.php    # Progress schema verification/repair and engine preflight; loaded by user-progress.php
  user-study-recommendations.php # Recommendation queues, deferrals and planning; loaded by user-progress.php
  user-progress-report-data.php # Shared progress report queries
  lms/
    credential-store.php      # Configuration-key authenticated encryption for provider credentials
    assignments.php           # Immutable assignment revisions, authoritative attempts, answers, and selected grades
    grade-delivery.php        # Provider-neutral mappings plus bounded ordered outbox worker
    google-classroom.php      # Fixed-origin Google OAuth, encrypted teacher connections, and bounded Classroom client
  wordset-isolation.php       # Wordset-owned category isolation/remapping
  wordset-templates.php       # Reusable wordset template bundles
  lib/
    php-compat.php            # Compatibility helpers for older PHP runtimes
    database-transactions.php # Shared transaction/savepoint ownership for progress, LMS and index writers
    export-job-files.php     # Per-job flock, append offsets and complete writes for file-backed exports
    complete-source-reads.php # Source error latching and touched cache recovery shared by exports/admin counts
    admin-quiz-counts.php     # Per-viewer bounded exact maintenance count snapshots; cron-loaded by words CPT
    webp-optimizer-summary.php # Cache-only global WebP notice and bounded per-viewer preparation
    webp-optimizer-queue.php   # Explicit queue checkpoints, sorted blocks and bulk selections
    content-routes.php        # Short course and lesson links plus bounded legacy resolution
    ipa-keyboard-analysis.php # Shared exact IPA token/count/alignment rules and scoped keyset reads
    ipa-keyboard-inventory.php # Bounded whole-wordset IPA/letter-map snapshot maintenance
    schema-maintenance.php    # Schema DDL admission, cron repair scheduling, and exact-owner installer leases
    expired-transient-maintenance.php # Bounded hourly cleanup for expired LL-owned database transients
    public-ajax-resource-guards.php # Atomic anonymous cache-miss budgets, leases, and bounded cache waits
    wordset-category-search-index.php # Durable bounded wordset category-search materializer
    wordset-category-search-incremental.php # Exact-word updates with source and lease fencing
    wordset-category-search-worker.php # Bounded CLI worker for managed background maintenance
    public-aggregate-worker.php # Dedicated bounded dictionary/count/recorder cache preparation
    flashcard-payload-materializer.php # Durable generation-scoped flashcard rows and signed page cursors
    sort.php                  # Shared sorting helpers
    text-display.php          # Display text normalization/helpers
    entity-translations.php   # Locale-keyed wordset/category/lesson display text translations
    wordset-language-settings.php # Per-wordset target/title/translation language settings
    wordset-grammar.php       # Grammar symbols/configuration and bounded grammar label rewrite job, loaded by wordset-taxonomy.php
    audio-originals.php       # Optional preserved-original audio helpers
    audio-file-analysis.php  # Shared isolated getID3 analyzer for uploads, recordings, and Speaking
    custom-stt-endpoint.php   # Wordset-scoped custom STT endpoint validation/storage
    internal-review-notes.php # Staff-only notes for words and prompt cards
    site-sync.php             # Wordset-scoped live/staging sync snapshots and merge planning
    dictionary-sources.php    # Dictionary source metadata/import attribution
    dictionary-static-cache.php # Public dictionary cache helpers
    public-static-cache.php   # Anonymous public-page cache helpers
    public-static-cache-lifecycle.php # Bounded public HTML inventory and cleanup
    dictionary-search-index.php # Dictionary normalized search index helpers
    dictionary-browser.php    # Dictionary import/search helpers
    dictionary-snapshot.php   # Dictionary export/snapshot helpers
    ll-matching.php           # Audio <-> image matching heuristics
    image-match-index.php     # Bounded normalized-title candidates for automatic audio/image matching
    media-proxy.php           # Signed image proxy for quizzes
    image-aspect.php          # Image aspect utilities for normalizer/admin tools
    image-animation.php       # Animated-image detection/helpers
    word-option-rules.php     # Word option group/conflict rules storage/helpers
    word-grid-bulk-operations.php # Durable owner-scoped word-grid bulk batches, rollback chunks, continuation, and undo
    image-hash.php            # Perceptual image hashing/similarity helpers
  api/
    automation-rest.php       # JSON-first automation endpoints with server-side guardrails
    lms-rest.php              # Cookie/nonce native assignment and attempt routes
    word-metadata-plan-rest.php # Durable word-metadata plan job helpers loaded by automation-rest.php
  pages/
    quiz-pages.php            # Auto /quiz CPT records + sync + assets
    embed-page.php            # /embed/<category> template
    default-shortcode-page-helper.php # Shared ensure/find/admin-action helpers for plugin-owned shortcode pages
    recording-page.php        # Recording page creation + login redirect
    editor-hub-page.php       # Editor Hub page creation + login redirect
    dictionary-page.php       # Dictionary page creation + settings-row controls
    site-tools-page.php       # Front-end Site Tools page creation + URL helper
    wordset-pages.php         # Wordset hub pages (main/progress/settings/hidden)
    wordset-editor.php        # Frontend wordset editor tool for filtering, bulk edits, media review, recording moves, and action undo
    wordset-transcription-review.php # Scoped recording transcription/IPA/review autosave tool
    vocab-lesson-pages.php    # Vocab lesson pages + enable/sync flows
    content-lesson-pages.php  # Content lesson routing/rendering
    wordset-games.php         # Wordset game catalog/runtime helpers
    picture-parts.php         # Bundled scene, image regions, and activity assets
  post-types/
    words-post-type.php
    dictionary-entry-post-type.php
    word-image-post-type.php
    word-audio-post-type.php
    vocab-lesson-post-type.php
    content-lesson-post-type.php
    prompt-card-post-type.php
  taxonomies/
    word-category-taxonomy.php # Category behavior plus aggregate wordset category-scope ID queries
    wordset-taxonomy.php
    language-taxonomy.php
    part-of-speech-taxonomy.php
    recording-type-taxonomy.php
  shortcodes/
    flashcard-widget.php
    quiz-pages-shortcodes.php
    word-grid-shortcode.php
    ranked-word-list-shortcode.php # [ll_ranked_word_list] + bounded generic rank-row importer helper
    editor-hub-shortcode.php
    site-tools-shortcode.php  # [ll_site_tools] sitewide settings + maintenance UI
    word-audio-shortcode.php
    semantic-mark-shortcode.php # [ll_mark] + legacy [color1]/[color2]/[color3]
    content-lesson-index-shortcode.php # [ll_content_lesson_index] + bounded legacy lesson shortcode shims
    wordset-page-shortcode.php
    wordset-buttons-shortcode.php
    audio-credit-grid-shortcode.php
    audio-recording-shortcode.php
    image-copyright-grid-shortcode.php
    language-switcher-shortcode.php
    dictionary-shortcode.php  # [ll_dictionary] + legacy dictionary shortcode aliases
  migrations/
    legacy-content-lessons.php # Resumable lessons, relations/link rewrites, and completion migration
  admin/
    admin-dashboard-menu.php
    settings.php
    user-progress-report.php  # Admin-only learner progress/usage report
    audio-processor-admin.php
    audio-image-matcher.php
    missing-audio-admin-page.php
    recording-types-admin.php
    bulk-translation-admin.php
    bulk-word-import-admin.php
    prompt-audio-import-admin.php
    dictionary-import-admin.php
    dictionary-sources-admin.php
    export-import.php
    site-sync-admin.php       # LL Site Sync admin workflow for pull/preview/push
    offline-app-export.php
    teacher-classes-page.php
    google-classroom-integration.php # Teacher/admin OAuth connection and bounded active-course screen
    example-sentence-migration.php
    ipa-keyboard-admin.php
    word-option-rules-admin.php
    split-word-admin.php
    duplicate-category-words-admin.php
    image-aspect-normalizer-admin.php
    image-webp-optimizer-admin.php
    orphan-media-admin.php
    word-images-fixer.php
    metabox-word-audio-parent.php
    uploads/
      upload-scope.php       # Shared wordset/category target-scope renderer
      audio-upload-form.php
      image-upload-form.php
    api/deepl-api.php
    api/assemblyai-api.php
  user-study.php
  i18n/language-switcher.php
  user-roles/
    wordset-manager.php
    ll-tools-editor.php
    learner-role.php
    audio-recorder-role.php
js/
  flashcard-widget/           # Modular quiz system
  audio-processor.js
  audio-image-matcher.js
  audio-recorder.js
  quiz-pages.js
  quiz-pages-shortcodes.js
  wordset-pages.js           # Lesson sorting, Progress analytics and quiz launches
  wordset-levels.js          # Curriculum level navigation and progress loading
  wordset-games-page.js     # Games page startup after game and speaking dependencies
  study-mutation-retry.js     # Shared retry rules for study preference mutations
  wordset-games.js
  picture-parts.js
  wordset-settings-media.js
  vocab-lesson-page.js
  vocab-lesson-print-page.js
  vocab-lesson-word-options-modal.js
  content-lesson-player.js
  content-lesson-progress.js
  content-lesson-admin.js
  text-document.js
  text-document-review-notes.js
  word-audio.js
  word-grid.js
  word-edit-modal.js
  manage-wordsets.js
  bulk-category-edit.js
  dictionary-shortcode.js
  editor-hub.js
  export-import-admin.js
  language-switcher.js
  login-window.js
  frontend-utility-menu.js
  public-viewport-guard.js
  self-check-shared.js
  site-tools.js
  wordset-buttons-refresh.js
  wordset-offline-export.js
css/
  language-learner-tools.css
  quiz-pages.css
  quiz-pages-style.css
  recording-interface.css
  audio-processor.css
  audio-image-matcher.css
  content-lesson-admin.css
  content-lesson-index.css
  content-lesson-pages.css
  dictionary-shortcode.css
  frontend-utility-menu.css
  language-switcher.css
  ranked-word-list.css
  self-check-shared.css
  site-tools.css
  vocab-lesson-admin.css
  vocab-lesson-pages.css
  vocab-lesson-word-options-modal.css
  wordset-games.css
  picture-parts.css
  wordset-offline-export.css
  wordset-pages.css
  flashcard/
    base.css
    mode-practice.css
    mode-learning.css
    mode-listening.css
templates/
  flashcard-widget-template.php
  quiz-page-template.php
  audio-image-matcher-template.php
media/
  right-answer.mp3
  wrong-answer.mp3
  play-symbol.svg
  stop-symbol.svg
data/
  iso-languages/              # ISO 639 language tables
vendor/
  getid3/                     # audio metadata
  plugin-update-checker/      # GitHub update checker
```
# Core data model (canonical)
## Custom post types
- `words` (public, REST)
  - Key meta: `word_translation`, legacy `word_english_meaning`, legacy `word_audio_file`.
  - Other meta: `word_example_sentence`, `word_example_sentence_translation`, `similar_word_id`.
  - Optional link meta: `ll_dictionary_entry_id` (links to umbrella dictionary entry).
  - Current image-migration state: the `words` featured image is a compatibility mirror only; new read paths should resolve the linked `word_images` record first via the effective-image helpers in `includes/post-types/word-image-post-type.php`.
  - Publish guard: requires at least one published `word_audio` when category config needs audio.
    - Bypass with `_ll_skip_audio_requirement_once` or filter `ll_tools_skip_audio_requirement`.
- `ll_dictionary_entry` (admin-facing umbrella entries)
  - Groups related `words` posts (e.g., different learnable forms) without changing `words` as the quiz/recording unit.
  - Imported dictionaries can store grouped structured senses in `ll_dictionary_entry_senses`, with derived summary/search meta for public browse/search and translation fallback lookup.
- `word_images` (public, REST)
  - Featured image is the media asset.
  - Meta: `copyright_info`, plus translation fields used by grids.
  - Canonical image record for vocabulary items; linked from `words` through `_ll_autopicked_image_id` and related matching/sync flows.
- `word_audio` (admin-only UI, REST)
  - Child of `words` via `post_parent`.
  - Meta: `audio_file_path`, `recording_date`, `speaker_user_id` or `speaker_name`, `_ll_needs_audio_processing`.
  - Terms: `recording_type` (isolation, sentence, question, introduction, etc).
- `ll_vocab_lesson` (public lesson pages)
  - Generated/synced from enabled wordsets and categories.
  - Routes are handled by custom rewrite rules rather than native CPT rewrites.
  - Lesson pages can include word grids, prompt-card grids, manager settings, prerequisites, text visibility, enabled games, desired recording types, and category-specific quiz config.
- Lesson results use `initialCategoryNames` for mode availability and restart because Practice prunes finished categories. Keep the activity label separate from the category display override. Self check needs a reviewed isolation reference on a playable target. See `docs/LESSON_ACTIVITIES.md` for the bounded lesson check and browser coverage.
- Vocabulary lesson activity settings live in `includes/lib/vocab-lesson-activities.php` as `_ll_tools_vocab_activity_settings`. Defaults preserve all supported activities; opt-in embedded mode replaces the study grid with a lesson-scoped quiz. The embed validates the exact lesson/category/wordset and password boundary; its launch choices and results obey the effective allowlist. Listen requires a bounded published playable-audio existence check, not expected recording types. Settings saves compare activities through a fresh, error-detecting read under the category settings lock: unchanged effective settings need no postmeta write, while actual changes retain the transactional-engine gate and atomic category/activity commit.
- `ll_content_lesson` (public content lessons)
  - Rewrite slug: `/lesson/<slug>`.
  - Meta includes wordset, lesson kind, media type/url, transcript source/format/cues, linked category ids, mix-in flag, and prerequisite category/content-lesson ids.
  - The `cloze` kind uses private `_ll_tools_content_lesson_cloze_source` metadata with `[[answer]]` markers and no vocabulary category requirement. `includes/content-lesson-cloze.php` owns bounded parsing, a shuffled token bank without the answer mapping, source-version validation, scoped author autosave, and server-verified completion. `js/content-lesson-cloze.js` supports drag/drop plus tap/keyboard selection. Shared static HTML is excluded. See `docs/LESSON_ACTIVITIES.md`.
  - Lesson kind defaults to `standard`; `article` renders migrated/editorial lessons without media chrome; `corpus_text` suppresses empty audio/video chrome and renders text-document payloads from the interlinear payload meta.
  - The resumable legacy lesson migration keeps the source post ID/URL, a sanitized category snapshot, exact repeated source-category ID rows, concepts, level, and unresolved relation audit data. Successful apply batches set one compatibility wordset option used by temporary shortcode shims. Exact source-category rows are the only public category-index query contract; do not query arbitrary serialized snapshots. A retained-source migration is a narrow compatibility exception: one published empty shadow target preserves prerequisite/completion identity while all generated links and direct requests resolve to the still-published source; any retained marker fails closed out of normal lesson/mix/corpus/AI/search/feed/REST/sitemap catalogs. The temporary `[display_prereq_tree]` compatibility index is the sole opt-in catalog exception: it may show a valid retained bridge as a compact source link so legacy navigation does not lose the editorial page. Production operators must follow `docs/LEGACY_LESSON_MIGRATION_RUNBOOK.md`.
  - Text-document payloads support public Text, Interlinear, and Sources views from `reading_units`, `source_lines`, `witnesses`, `display_rows`, and regular interlinear `tokens`; ordinary learning-content interlinears remain staff-gated.
  - Corpus collection links resolve through the saved `_ll_tools_corpus_text_grid_collection` page index and a positive/negative transient. Save/delete hooks maintain the index; pre-index pages use only the bounded 20-candidate legacy lookup before materializing it. Do not restore a request-time scan of every Page.
  - Can render inside the mixed wordset lesson grid when `show_in_mix` is enabled.
- `ll_prompt_card` (admin UI, REST)
  - Prompt-first quiz/lesson cards that can use prompt text/audio/image plus correct and wrong answer word ids.
  - Can be surfaced in lesson grids, recorder queues, quiz payloads, progress tracking, and internal review notes.
- `ll_teacher_class` (hidden CPT)
  - Stores wordset-scoped class records with teacher ownership and learner membership.
  - Managed primarily through the wordset Classes view; invite and manual-assignment helpers live in `includes/teacher-classes.php`.
  - Invite-only registration accepts a signed signup token for a published class from the invite request or the registration form's same-origin return URL. After signup, the authenticated visit to that URL validates the token again before enrolling the learner.
  - Both the frontend and legacy wp-admin Classes surfaces page class/account results and hydrate at most one learner-progress page. Keep class/account queries at `page_size + 1`, use `ID ASC` after title/display-name ordering so offset pages are deterministic, preserve the selected teacher outside the current account page, globally order admin progress before applying its bounded `number`/`offset`, reset empty class pages, clamp stale final learner-page requests, and label paged progress metrics as page-scoped rather than rebuilding full-class aggregates during an interactive request. Frontend sortable columns must toggle in both directions even when their default is descending, preserve focus/`aria-sort`, and keep unavailable values at the stable tail in either direction.
- LMS assignment and delivery tables (custom InnoDB tables)
  - `ll_tools_lms_assignments` and `ll_tools_lms_assignment_revisions` bind an opaque assignment to one owned class/wordset and a bounded immutable closed-response manifest revision.
  - `ll_tools_lms_assignment_attempts` and `ll_tools_lms_attempt_answers` bind one current class learner to an attempt and preserve the first idempotent server-validated answer for each frozen item. A client never submits correctness or a score.
  - `ll_tools_lms_assignment_grades` stores the revision-pinned grade selected under the immutable `first`, `latest`, or `best` policy with a monotonic grade revision.
  - `ll_tools_external_identities`, `ll_tools_grade_destinations`, `ll_tools_grade_recipients`, and `ll_tools_grade_deliveries` retain only local IDs, keyed hashes, canonical grade snapshots, leases, and redacted diagnostics. Raw provider identifiers and credentials belong in a provider-owned encrypted/mapping store, not the generic outbox.
  - `ll_tools_google_classroom_connections` stores one teacher's refresh credential in a context-bound authenticated envelope; `ll_tools_google_classroom_oauth_states` stores short-lived one-use state/PKCE envelopes. Neither table stores a plaintext token.

## Taxonomies
- `word-category` (flat; attached to `words` and `word_images`)
  - Translation meta: `term_translation` when translation is enabled.
  - Quiz config meta: `ll_quiz_prompt_type` (audio|image|text_translation|text_title), `ll_quiz_option_type` (image|text_translation|text_title|audio|text_audio).
  - Desired recording types: `ll_desired_recording_types` (list of slugs; sentinel `__none__` disables recording for the category).
  - Helpers: `ll_tools_get_category_display_name()`, `ll_tools_get_category_quiz_config()`, `ll_can_category_generate_quiz()`.
- `wordset` (flat; attached to `words` and `ll_prompt_card`)
  - Meta: `ll_language`, `ll_wordset_recorder_text_visibility`, `manager_user_ids` (canonical multi-manager list), legacy `manager_user_id` primary mirror.
  - Capabilities: `edit_wordsets` etc; non-admins see only managed wordsets.
  - Active wordset resolution: `ll_tools_get_active_wordset_id()`; default seeded on activation.
- `language` (attached to `words`, populated from `data/iso-languages` on first run).
- `part_of_speech` (attached to `words`).
- `recording_type` (attached to `word_audio`).

## Common meta and flags
- `_ll_tools_word_category_id` on generated `ll_quiz_page` records; legacy generated Pages may carry it until migration.
- `_ll_picked_count`, `_ll_picked_last`, `_ll_autopicked_image_id` for image matching usage tracking.
- `_ll_needs_audio_processing` for unprocessed audio queue.

# Deferred maintenance notes
## Editor Hub product review
- The Editor Hub remains loaded for shortcode/page compatibility and for existing
  login redirects, but it is no longer linked from the primary front-end utility
  nav.
- Before expanding or promoting this surface again, decide whether to rebuild it
  around current wordset-editor workflows or remove the standalone hub if no
  active users depend on it.

## Routing scalability migration
- Wordset/vocab-lesson routing scalability should be planned as a standalone
  compatibility migration. Do not replace the current root pretty routes without
  tests for existing bookmarks, canonical query URLs, reserved subpage slugs,
  vocab lesson URLs, and `/embed/<category>?wordset=<slug>&mode=...`.

## Word image migration follow-up
- Current direction: keep `word_images` as the canonical image object and treat the `words` post thumbnail as legacy compatibility state until all remaining consumers are migrated.
- Short-term follow-up:
  - Continue replacing direct `words` thumbnail reads (`has_post_thumbnail()`, `get_post_thumbnail_id()`, `get_the_post_thumbnail_url()`) with the effective-image helper layer in `includes/post-types/word-image-post-type.php`.
  - Keep wp-admin from being the primary authoring surface for word images; prefer linked-image editing flows in the Editor Hub, wordset tools, or other front-end management UI.
  - When adding new image-aware features, wire them to the linked `word_images` record instead of storing new image state on `words`.
- Later cleanup, once UI coverage is complete:
  - Move image maintenance/fixer workflows out of wp-admin utilities and into the normal plugin UI where practical.
  - Remove `thumbnail` support from the `words` post type after all read/edit paths no longer depend on it directly.
  - Retire one-way mirror/sync code and legacy fixer assumptions that exist only to support duplicated image state on `words`.

## Flashcard payload follow-ups

### Random Practice question banks

`includes/lib/quiz-sampling.php` owns the optional category setting
`ll_quiz_question_limit`: zero/missing means all questions; enabling Random
selection defaults to 15, with a staff-entered whole number of at least 5.
Lesson settings autosave through their existing scoped nonce/revision transaction;
taxonomy settings, category copies, import/export and offline bundles carry it too.
The limit applies per category to whole-category Practice launches. Explicit
Progress selections and bounded study plans keep their chosen identities; other
quiz modes remain unchanged. Missed questions can repeat, so the limit counts
distinct questions rather than answer clicks.

The loader creates an attempt seed, reuses it for Retry, and replaces it on
Repeat/restart. The public payload endpoint reads the saved limit and selects from
one complete materialized generation. Only target identity metadata is scanned;
payload hydration stays capped at 30 targets plus bounded distractors per page.
Signed cursors bind scope, generation, seed and count. Target membership uses exact
item IDs, never shared answer/progress IDs; distractor-only/support rows cannot
be sampled. Additional answer choices may come from outside the sample. Offline
exports sample their already-bundled rows and retain the full option pool.
`QuizSamplingTest.php` and `flashcard-quiz-sampling.spec.js` cover this contract.
- The durable server protocol is paged. Generic flashcard-widget launches and
  the remaining specialized wordset flows can still drain every materialized
  page for a selected category before launch. Logged-in filtered and broad
  non-learning wordset selections are the bounded reference path: one
  `ll_user_study_selection_launch_plan` request either returns the complete
  matching ID-only session divided into capped, category-aware chunks or fails
  closed when a sparse layout cannot form valid rounds within the hard category
  cap. Candidate-specific requests hydrate only the current chunk; after exact
  coverage validation, pass those rows directly into the flashcard runtime with
  no second fetch for the same chunk. Append the server-planned transport chunks
  serially inside one logical practice session before rendering final results;
  do not restore full selected-category drains or hydrate all matching
  categories at once. Extend that contract deliberately if learning or another
  specialized flow moves to bounded startup.
- Prompt-card work is bounded to five prompt cards per materializer batch by
  default, but one prompt may still collect and hash up to 300 support images in
  that foreground lease. A nested prompt/support cursor or a separate bounded
  hash materialization is still needed; lowering the support ceiling alone can
  silently remove legitimate prompt options.
- Semantic signature drift currently warms a replacement generation and rejects
  stale cursors. Release-only legacy signatures may be adopted in place only
  through the bounded exact-formula compatibility path described above. There
  is no general last-known-good serving path for flashcard payload rows.
  Adding one requires an explicit compatibility and privacy design so a prior
  public or viewer-scoped generation cannot cross locale, presentation,
  visibility, wordset, or content-epoch boundaries.

## User meta and per-user state
- User study state (from `includes/user-study.php`):
  - `ll_user_study_wordset`, `ll_user_study_categories`, `ll_user_study_starred`, `ll_user_fast_transitions`.
  - `ll_user_star_mode` is legacy cleanup-only state. Starred-only mode is session/runtime state and must not be saved as persisted user meta.
- Audio recorder config (from `includes/user-roles/audio-recorder-role.php`):
  - `ll_recording_config` (wordset, category, recording type filters, allow_new_words, auto_process_recordings).
  - `ll_recording_page_id` (custom internal page override on login; legacy same-site URLs are migrated when encountered).

# Settings and options
Core settings live in `includes/admin/settings.php`:
- `ll_target_language`, `ll_translation_language`.
- `ll_enable_category_translation`, `ll_category_translation_source`.
- `ll_word_title_language_role` (target vs translation).
- `ll_max_options_override` (max multiple-choice options).
- `ll_flashcard_image_size` (small/medium/large).
- `ll_hide_recording_titles` (fallback recording UI default when no wordset-specific recorder text setting applies).
- `ll_quiz_font` and `ll_quiz_font_url` (font selection; fonts must already be enqueued by theme/plugin).
- `ll_update_branch` (`main` stable release asset channel, `dev` branch-testing channel).
- `ll_user_progress_events_retention_days` (retention for detailed learner activity events; summary progress stays until erasure/deletion).
  The daily retention cron and its deduplicated continuation keyset-scan the
  event primary key in hard-capped batches (500 rows by default, 2,000 max),
  capture one durable high-water event ID for each complete pass, delete only
  expired IDs from the selected batch, and persist the cursor only after a
  successful delete. Each callback holds a site-scoped MySQL advisory lock for
  the complete read/delete/state transition so overlapping cron workers cannot
  overwrite or clear another pass. The fixed pass ceiling must let the cursor
  reset even when new events arrive faster than continuations drain them, so
  rows scanned while fresh can be revisited after they age. Do not restore a
  timestamp-only unbounded DELETE, an open-ended primary-key pass, or unfenced
  cursor/ceiling writes.

Transcription and orthography behavior must be configurable at the site,
wordset, recording type, or entry/word-bound setting layer. Do not hard-code
new language-specific, site-specific, or wordset-specific transcription rules
in plugin code; if a production language needs another exception or phonetic
allowance, add a reusable setting and tests that prove an individual site or
wordset can opt into it.

# Public UI surfaces and routes
## Shortcodes (user-facing)
- `[flashcard_widget]` (controller: `includes/shortcodes/flashcard-widget.php`)
  - Attributes: `category`, `mode`, `embed`, `quiz_mode` (practice|learning|listening|gender|self-check), `wordset`, `wordset_fallback`.
- `[quiz_pages_grid]` and `[quiz_pages_dropdown]` (`includes/shortcodes/quiz-pages-shortcodes.php`).
  - Cold public reads use a durable stale snapshot and never run the synchronous full rebuild inline. Refreshes persist generation-scoped chunks, keyset-query one canonical quiz-page post-type batch at a time (100 rows by default, hard cap 250), serialize resets behind the scope lock, fence writes by lock token plus durable generation, and atomically replace the latest manifest only after current and legacy phases finish. When epochs advance before any usable latest snapshot exists, preserve and finish the one valid partial generation before scheduling its replacement, but only while its plugin-versioned builder token matches; a deploy resets incompatible partial chunks. A genuinely empty stale snapshot, or an explicit-scope snapshot whose rows are all obsolete or unviewable, is not usable evidence for discarding the only advancing generation. The worker disables persistence of derived category/count/gender/aspect/default-wordset/eligibility transients so a large cold catalog does not create hundreds of database writes, while request/object caches remain available. Manifest readiness verifies every chunk without assembling the catalog, interrupted publication keeps old chunk references recoverable, AJAX/manual continuations suppress unrelated cron work, and the signed no-JavaScript refresh link directly advances one bounded worker batch. The loading UI permits 120 bounded continuations by default. Keep the synchronous full rebuild helper limited to explicit maintenance and compatibility tests.
  - Each bounded catalog row batch is atomic: an incomplete category, visibility, effective-wordset, quiz-config, sign-mode, media, or default-wordset read leaves both the latest manifest and the partial cursor unchanged.
  - With wordset isolation enabled, default quiz wordset discovery checks the owner first, then tests only existing copies in the other wordsets. Treat a failed copy lookup as incomplete. `DefaultQuizWordsetResolutionTest` guards against empty copies and category cache invalidations during discovery.
  - A popup launch card is authoritative for its wordset, quiz mode, display mode, prompt type, and option type. The localized flashcard category registry may be paged and may not yet contain that card's category, so `llOpenFlashcardForCategory()` must synthesize or update the launch category from the trigger attributes before widget initialization. Do not require the target category to be present in the initial registry. Canonical regressions: `tests/e2e/specs/quiz-popup-text-translation-options.spec.js` and `tests/e2e/specs/text-to-text-learning-intro.spec.js`.
- `[word_grid]` (`includes/shortcodes/word-grid-shortcode.php`).
  - Incomplete visibility returns non-success HTTP 503; lesson AJAX maps it to retryable `visibility_unavailable` and refuses small-grid/page/static HTML cache publication instead of storing a successful empty grid.
  - Explicit wordset scope and every selected word must pass current frontend visibility before rendering. `ll_tools_filter_viewable_vocab_posts()` in `includes/taxonomies/wordset-taxonomy.php` is the shared bulk boundary: read raw wordset/category memberships in 200-post batches, resolve each distinct term once, and retain a shared word only when it has an accessible membership in each assigned taxonomy. Propagate incomplete membership/visibility reads through its completeness flag and render no partial output; never treat a failed read as an unassigned public word. `VocabShortcodePrivacyTest` guards scoped and unscoped selectors plus retry and query bounds.
  - `includes/shortcodes/word-grid-shortcode.php` loads `includes/lib/word-grid-bulk-operations.php`; bulk POS and grammar changes use its owner-scoped durable operations. Each request persists a `preparing` batch before creating its non-autoloaded rollback chunk, revalidates the saved target IDs against the current lesson scope, lease-fences state writes, verifies mutation readback, and only then advances the keyset cursor. Status/Continue/Undo survive reload; a generic recovery row keeps Undo reachable when a grammar feature is later disabled. Undo runs newest chunk first, verifies restoration before retiring a chunk, and skips only rows whose relevant state changed outside the recorded bulk/failed-write states. Operations expire after one day by default (filterable from one hour through seven days), and token cleanup deletes rollback chunks in bounded scheduled batches. Do not restore browser-owned rollback snapshots or unbounded one-request bulk mutations.
- `[ll_ranked_word_list]` (`includes/shortcodes/ranked-word-list-shortcode.php`, CSS: `css/ranked-word-list.css`).
  - Resolves one exact visible `word-category`, reads a list-scoped page query argument, and queries at most 100 published `words` ordered by the numeric `_ll_tools_word_rank` meta plus ID. Word/meta/term data is primed for the page and audio uses one parent-scoped bulk collection instead of a query per row. `ll_tools_import_ranked_word_rows()` accepts at most 200 already-parsed associative rows, resolves only explicit IDs or bounded exact-title matches, writes only the rank meta key, verifies writes, and reports unchanged rows idempotently; it deliberately exposes no public mutation endpoint or whole-site discovery scan.
- `[word_audio]` (`includes/shortcodes/word-audio-shortcode.php`, JS: `js/word-audio.js`).
  - Published-word selectors use `ll_tools_user_can_view_vocab_post()` and its shared bulk visibility boundary before audio resolution; unpublished previews still require per-post edit capability. Host privacy resolves from the current main query rather than an earlier request-local host snapshot. Canonical guards: `VocabShortcodePrivacyTest` and `WordAudioCapabilityRegressionTest`.
  - The public control is a fixed 1.5rem inline square. Keep its wrapper-qualified element selector and explicit size/reset declarations in `css/language-learner-tools.css`; generic Astra, Elementor, and other theme `button` rules must not enlarge or recolor it. Canonical browser regression: `tests/e2e/specs/word-audio-theme-resilience.spec.js`.
- `[ll_mark]` plus legacy `[color1]`, `[color2]`, and `[color3]` (`includes/shortcodes/semantic-mark-shortcode.php`).
  - The canonical `tone` allowlist is `orange|blue|green`; unsupported values fall back to orange and are never reflected into classes or styles. All tags emit class-only inline markup, expand nested shortcodes, and restrict the nested result to safe phrasing elements so block markup cannot create invalid span nesting. Canonical marks use accessible darker colors plus distinct underline cues; compatibility aliases preserve TurkishTextbook's exact orange (`#ff6600`), blue (`#0066ff`), green (`#77b300`), and bold presentation through theme-resistant public CSS.
- `[ll_content_lesson_index]` (`includes/shortcodes/content-lesson-index-shortcode.php`, CSS: `css/content-lesson-index.css`).
  - Resolves exactly one visible wordset, optionally filters the migration's exact repeated legacy category-ID meta, groups one page by `menu_order` lesson level, and renders previous/next links through a list-scoped query argument. Signed-in cards distinguish completed, ready (all direct prerequisites complete, including lessons with none), and prerequisites-incomplete states from the already-primed page meta plus one compact user completion lookup; do not replace that bounded overlay with per-card prerequisite queries. Page size and numeric page caps are both 100.
  - Temporary `[display_prereq_tree]`, `[custom_header]`, `[custom_footer]`, `[regex_linker]`, and `[signup_link]` shims register only when no other plugin owns the tag. They resolve stable migrated source mappings, use bounded prerequisite/dependent helpers, sanitize cached linked HTML, and use current front-end auth URLs. Do not port the legacy debug shortcode, whole-site reverse scans, or global theme CSS dequeues.
- `[wordset_page]` / `[ll_wordset_page]` (`includes/shortcodes/wordset-page-shortcode.php`).
  - Dedicated wordset homes show content lessons by default. The wordset-level `ll_wordset_show_content_lessons` setting may suppress both featured and mixed content-lesson cards without changing lesson publication or bounded-index visibility; missing meta must preserve the historical visible default, and anonymous lazy-card fallback payloads must honor the same setting.
  - A shortcode page whose slug matches its wordset redirects to the dedicated canonical route. A differently named retirement page redirects only with the explicit `redirect_to_canonical="1"` attribute; preserve safe query arguments and never infer that redirect from an ordinary embedded wordset hub.
  - A wordset-owned category may carry one optional compact card reference (`ll_category_card_reference_url` plus an optional label). Read it only from the exact owned term, accept only single-slash site-relative or HTTP(S) URLs, omit empty fields from compact runtime payloads, and keep PHP and client-side card renderers equivalent so lazy loading/search/sorting cannot drop it.
- `[wordset_buttons]` / `[ll_wordset_buttons]` (`includes/shortcodes/wordset-buttons-shortcode.php`).
  - Logged-in reviewers see a waveform and pending recording count on eligible cards, including while lesson totals load. `ll_audio_processor_wordset_pending_totals()` checks processor access per wordset and groups Queue and Duplicates in one query. Keep these counts out of public HTML caches, navigation manifests and lesson snapshots.
  - The initial homepage can read nonexpiring numeric lesson totals from `includes/shortcodes/wordset-button-count-snapshots.php`. New category setup, lesson publication, preview promotion and quiz edits keep the previous totals during a background recount. Hiding, removing or moving existing lessons and changing access invalidate saved totals. Polls can reuse a current worker result covering every requested course.
  - Count generations are bounded and keyed by user identity plus current structural/content epochs because private-category grants can differ even for identical visible wordset IDs. A fully materialized anonymous generation also publishes a durable navigation manifest for the site, locale, shortcode tag, and `hide_empty` scope. That manifest deliberately survives ordinary plugin/content/structural epoch invalidation and stores only the last exact positive public term IDs, lesson counts, and lesson-count-descending order; partial generations never update it or become authoritative. Every manifest read intersects those IDs with the viewer's current visibility scope and re-resolves the current display label, canonical URL, privacy state, and button image instead of trusting stored card metadata. Deleted or newly hidden terms disappear immediately, while new or previously zero-count terms remain absent until a later exact generation proves them positive.
  - While current exact counts rebuild, a manifest-backed shell renders those current links, labels, and images immediately in the same stable card geometry as the completed result; only the count pill shimmers. For a signed-in viewer, exact current authorization may add private wordset terms to that hydrating shell even when no shared public manifest exists; `manifest_found` still reports false in that case, and an incomplete visibility read returns no private navigation; their positive sentinel is presentation-only and is never displayed or published as an authoritative count. Completion updates retained keyed cards in place, removes no-longer-positive cards, appends newly eligible cards, and replaces the shimmer with the authoritative count without reordering retained cards or dropping focus. The newly published exact lesson-count order takes effect on the next page render. A cold context with neither a durable public manifest nor authorized private navigation renders a fixed three-card, 16:9 skeleton rather than exposing optimistic raw taxonomy membership. With `hide_empty="1"`, both manifest re-resolution and exact generation still honor current WordPress taxonomy relationship emptiness. Links remain usable if count polling reaches Retry. An incomplete signed-in scope may combine currently authorized private hydrating cards with this public manifest or complete anonymous public HTML from the structurally scoped LKG/exact cache; it must never publish private markup to shared storage or reveal private terms that the current viewer cannot access.
  - Initial shortcode rendering never advances a cold count batch inline. The authenticated, nonce-protected `ll_tools_wordset_buttons_refresh` loader advances one bounded batch at a time. A cold anonymous render is marked non-cacheable and emits a rate-limited `ll_tools_wordset_buttons_status` poll whose expiring HMAC scope token binds the normalized shortcode context. In addition to checking complete exact/LKG output and keeping the deduplicated cron continuation scheduled, the public status path uses a global context-keyed admission window to let at most one caller advance one bounded builder batch; anonymous progress therefore does not depend solely on WP-Cron, while concurrent visitors cannot all launch the same scan. Non-admitted callers receive bounded retry timing. Complete anonymous HTML and the durable positive manifest publish only behind captured render-context fences, and any mid-render epoch drift is refused. Both loaders publish counts only after exact completion and stop at a reachable Retry state on failure; no partial count, partial membership, or partial order is user-visible as authoritative. Continuation cron events carry the initiating user ID, restore that context only around the worker, and restore the prior user afterward. An authoritative complete-empty scope remains empty. Direct role-change invalidation is tracked separately in the maintenance backlog.
  - Page builders may cache a rendered shortcode-widget fragment without invoking the shortcode callback on the next request. On a singular Elementor page whose page-scoped `_elementor_data` contains either registered tag, pre-enqueue the existing inert refresh runtime so an anonymous incomplete fragment always has a status consumer; do not use that compatibility path to expose authenticated mutation data or to scan unrelated pages.
- `[audio_recording_interface]` (`includes/shortcodes/audio-recording-shortcode.php`).
  - The site-specific WordPress user option `ll_tools_recorder_keep_mic_on` defaults to off. A value of `'1'` checks the microphone reuse controls for that account on page load. The recorder can uncheck them for the current page. A Record tap starts microphone access. Each take gets a separate recording, and the input closes after 60 seconds of inactivity or when the page is hidden.
  - Focused category reads use `fetchJsonWithDeadline()` through response-body JSON parsing. Native transport/parser failures show localized feedback, retain the buffered prompt/cursor, and require an explicit user retry; selected-category generation checks reject late prior reads. These read deadlines must not replay ambiguous draft creation or upload writes. Browser guard: `audio-recorder-category-switch.spec.js`.
- `[audio_upload_form]` and `[image_upload_form]` (bulk upload helpers in `includes/admin/uploads/`).
- `[image_copyright_grid]` (`includes/shortcodes/image-copyright-grid-shortcode.php`).
- `[ll_language_switcher]` (`includes/shortcodes/language-switcher-shortcode.php`).
- `[ll_dictionary]` (`includes/shortcodes/dictionary-shortcode.php`).
- `[ll_corpus_text_grid]` / `[ll_text_document_grid]` (`includes/pages/content-lesson-pages.php`).
- `[ll_site_tools]` (`includes/shortcodes/site-tools-shortcode.php`).
- `[audio_credit_grid]` (`includes/shortcodes/audio-credit-grid-shortcode.php`).

## Routes
- `includes/lib/content-routes.php` resolves the short course, view and lesson URLs. Three fixed `/wordsets/` rewrite rules support older links and disambiguate lessons named after views, such as `/wordsets/<wordset>/lessons/settings/`. Accessible, published destinations can redirect GET and HEAD requests with their query parameters intact. POST requests render in place. Real pages and posts, embeds and quizzes take precedence unless the `ll_tools_wordset_page_allow_conflict` filter explicitly allows an override. Query URLs remain available when permalinks are disabled or paths collide. Check named routes in `ContentRoutesTest`, `WordsetCanonicalUrlTest` and `VocabLessonShortRoutesTest`. The versioned rewrite migration avoids rebuilding rules for each wordset. Request-local conflict lookups check up to 100 names per batch and expire when the blog or post generation changes.
- `/quiz/<category>` auto pages (created/synced by `includes/pages/quiz-pages.php`).
  - Optional params: `?mode=practice|learning|listening|gender|self-check`.
- `/embed/<category>` embed page (handled by `includes/pages/embed-page.php`).
  - Optional params: `?wordset=<slug>` and `?mode=practice|learning|listening|gender|self-check`.
- `/<wordset>/` wordset hub pages (`includes/pages/wordset-pages.php`, shared routes in `includes/lib/content-routes.php`).
  - Views: main, `progress`, `hidden-categories`, `settings`, `games`, and `classes`.
  - Zazaca Ogren retired both Picture Parts pilots. The site gate in `includes/pages/picture-parts.php` disables the legacy cards, scripts and course data. The Games page retains its cache bypass. The English tree remains available on other eligible sites for wordset staff.
  - Family Tree appears on the full Games page of enabled courses. `includes/pages/family-tree.php` resolves the visible course graph and published recordings. `js/family-tree-launch.js` opens the game, and `js/family-tree.js` handles pan, zoom, playback paths and visible practice targets. See `scripts/PRIVATE_GAME_DEMOS.md` for configuration.
  - Hidden Categories scopes lesson eligibility and counts to the learner's hidden IDs. The initial render and authenticated `ll_tools_wordset_page_hidden_cards` requests prepare up to 12 previews at a time. Each continuation checks current goals, scope and access. Cards remain inspectable and reversible until navigation. Hub and lesson actions share `js/study-mutation-retry.js` for explicit lock refusals. See `WordsetProgressHiddenCategoriesTest` and `wordset-hidden-categories.spec.js`.
  - Wordset and vocabulary page request caches use `includes/lib/site-request-cache.php`. Switching blogs starts fresh lookup buckets. Rebuild leases retain their owning blog across a nested switch. `MultisiteRegistrationAndMaintenanceTest` covers colliding post IDs and concurrent same-key leases.
  - The settings view can launch the Wordset Editor tool (`ll_wordset_tool=editor`, implemented in `includes/pages/wordset-editor.php`) for searchable word tables, media-status filters, bulk category/status/review actions, recording moves, saved views, and recent-action undo. Category splitting uses one selection form shared with the row checkboxes, defaults to checked words, and offers an explicit all-matching batch scope. Its destination replaces only the source membership, preserves word status and other categories, validates the source selection and single destination before creation, and opens the destination editor with narrow search/media filters cleared after a successful move. Keep publish/draft bulk actions outside split mode; `WordsetEditorToolTest` and `wordset-category-split.spec.js` guard the form wiring and persisted result. Copy/Split Word is available both in table rows and in the shared word editor popup used by lessons (`includes/shortcodes/word-grid-shortcode.php`). It uses `includes/lib/word-copy.php` and `js/word-copy-dialog.js`; retaining the original recordings is the default, and selected moves are explicit. Popup triggers carry their wordset nonce, require saved edits, and invalidate detached markup after completion. See `docs/FRONTEND_RECORDING_TOOLS.md` and `word-copy-popup.spec.js`.
  - `ll_wordset_tool=transcription-review` loads `includes/pages/wordset-transcription-review.php` and its dedicated JS/CSS for scoped recording search, playback, transcription/IPA edits, and review-note autosave. The existing `transcription` tool continues to configure providers. See `docs/FRONTEND_RECORDING_TOOLS.md` for entry points and regression guards.
- `/<wordset>/<lesson>/` vocab lesson pages (`includes/pages/vocab-lesson-pages.php`, shared routes in `includes/lib/content-routes.php`).
  - The bundled template checks `post_password_required()` before deferred shells, grid data, guest nonces, or print output and renders the core password form with no-cache headers. `ll_tools_get_vocab_lesson_grid` independently checks the current password cookie before cached or paged payload access; a guest nonce is not password authorization. Unlocked visitors retain lesson access, but password-bearing lesson HTML cannot enter shared public static files. `VocabLessonPasswordAccessTest` covers template/AJAX access, including already-warm grid payloads; `PublicStaticCacheTest` guards static HTML exclusion.
  - `ll_tools_vocab_lesson_grid_initial_html` can render up to 20 standard lesson cards with the page. `ll_tools_vocab_lesson_inline_grid_limit` can lower the cap to zero. The candidate query reads at most one extra row to detect overflow. Oversized grids and busy builds use the deferred loader. Guest builds share the AJAX miss budget and lock. Personalized grids bypass the guest cache, with staff edit panels still loaded on demand.
  - Course-wide editor keyboards read the saved symbol inventory and counts from `includes/lib/ipa-keyboard-inventory.php`. Missing letter maps use the scheduled rebuild. Explicit word selections retain their scoped reviewed symbols. See `WordGridIpaKeyboardSortTest` and `VocabLessonDeferredGridTest`.
  - Anonymous paged grid misses reserve atomic lesson and client budgets before order preparation; default lesson allowance scales only to the bounded scan/page count, while explicit filtered limits remain exact. Completed page hits precede order-state reads/scans and spend no miss budget. Publish a durable transient checkpoint before acknowledging progress; failed persistence returns retryable `checkpoint_failed` HTTP 503 without an object-cache-only success. Admission failure returns HTTP 429 with `Retry-After`. `VocabLessonDeferredGridTest` guards these paths.
  - `js/vocab-lesson-page.js` bounds preparation to 120 seconds overall and 30 seconds without advancing scans by default. Expiry clears polls, generation-fences pending reads, retains rendered cards, and exposes Retry. Invalid cursors receive one automatic replacement restart; a repeated rejection exposes an explicit fresh-cursor Retry. Canonical mock coverage: `vocab-lesson-deferred-grid.spec.js`.
- Vocab lesson category counts use compact relationship aggregates. When image eligibility includes wordset-isolated image copies, `ll_tools_effective_word_image_presence_sql()` materializes the target wordset's eligible source-image IDs once; do not restore a correlated owner/source postmeta scan per candidate word or replace the compact count with whole-wordset post hydration.
- Standard vocab lessons above the generic paging threshold (48 visible words by default) use `ll_tools_get_vocab_lesson_grid` as a serial bounded loader for learners and staff. It keyset-scans at most 128 candidate IDs per preparation request, materializes the exact filtered/manual/grouped/title order behind an exact-owner lock, then renders at most 24 word cards per signed cursor page. Public and per-user staff order states are separate; staff scans also retain drafts and published words hidden by missing presentation media, moving those warning cards to the end rather than dropping them from candidate-specific pages. Staff pages render lightweight edit triggers rather than embedding the rich hidden editor and full wordset category catalog in every card; `ll_tools_get_word_edit_modal_grid` hydrates one detached editor only after an edit click. The browser replaces the shimmer shell with the first real page, appends later pages one request at a time, retains already-rendered cards on failure, and enforces a request timeout with Retry. Keep this category-agnostic; prompt-card lessons retain their specialized path.
- Interactive category deletion from wordset and vocab-lesson pages always creates or continues the shared wordset-level durable delete job. The job persists before mutation, removes at most 25 linked lessons or words per request by default (hard cap 100), serializes the shared term-meta map with a token-fenced wordset lease plus a rollback-expiring bridge for the previous per-category lock namespace, and commits state in a transaction that locks and revalidates both lease rows. Continuations reconcile remaining rows after interrupted or failed writes, can finalize after the term is already gone, and keep Continue/Retry progress visible until completion. Category, owner, linked-content, and remaining-count reads fail closed; both the delete commit and missing-term recovery verify that the category taxonomy and term-meta rows are absent before recording completion. `ll_tools_wordset_page_run_category_delete_batch()` is the sole supported mutation helper; do not restore a synchronous compatibility wrapper.
- Published vocabulary lessons use the shortest unambiguous category segment under `/{wordset}/` when the stored category slug repeats that wordset as a suffix. Exact lesson slugs and reserved wordset views take precedence. Alias lookup uses bounded exact taxonomy slug candidates and published lesson IDs within the wordset, preserving taxonomy and post identities. The legacy GET and HEAD routes redirect after visibility checks and before public HTML cache delivery. See `VocabLessonShortRoutesTest`.
- Global vocab-lesson settings and scheduled full syncs only queue the durable cleanup/sync reconciliation state; each cron continuation keyset-checks at most 10 existing pages or discovers at most 10 category candidates for one enabled wordset (hard cap 50), persists cursors/counts/failure state, and reschedules until completion. A full quiz/vocab request that arrives behind an active pass must persist its own CAS-token intent and distinct one-shot event, leave the active scope/cursor intact, then queue a fresh cursor-zero pass (including every enabled vocab wordset) only after the prior pass stops; worker-event transport calls and the daily safety net must not create recursive follow-up generations. Forced quiz orphan cleanup is monotonic while requests coalesce, and a request is consumed only after its exact fresh child state and normal worker event are both readable. Deactivation clears both owned transports but preserves child/request state; activation and early `admin_init` must re-arm pending requests and active child states. Reconciliation of an already-canonical lesson must not call `wp_update_post()`, rewrite identical identity meta, or rotate the wordset lesson-cache generation; title/content/status/slug/meta drift, creates, restores, and duplicate cleanup remain real mutations and must invalidate normally. Keep the synchronous `ll_tools_sync_vocab_lesson_pages()` helper out of web/admin/cron entry points.
- Enabled vocab-lesson wordsets are normalized and filtered to existing `wordset` terms with one set-based ID query before category maintenance. Preserve configured order, fail open to the normalized stored IDs on a taxonomy-query error, and do not write from this read path. Existing wordset create/delete mutations own physical pruning of stale option IDs under the auto-sync suppression guard; do not restore per-ID existence or deepest-count scans for deleted wordsets.
- A lesson card's link copies its canonical lesson URL with `#word-{ID}`. `js/vocab-lesson-page.js` checks the fragment at startup, on hash changes and after grid renders. It focuses and highlights the matching card once, even during paged loading. For a short link, use `/{wordset}/{word-or-translation}`. After existing lesson and section routes, `includes/lib/vocab-lesson-word-links.php` redirects a unique whole match in the current search index to its accessible lesson card. Ambiguous matches and a rebuilding index leave the explicit fragment link available. See `VocabLessonShortRoutesTest`, `VocabLessonDeferredGridTest` and `vocab-lesson-deferred-grid.spec.js`.
- Routing maintenance note: wordset and vocab-lesson pretty routes are currently
  registered per enabled wordset. A future scalability migration should add a
  small fixed route shape, preserve or narrowly redirect existing root pretty
  URLs, and keep `/embed/<category>?wordset=<slug>&mode=...` untouched for
  embedded quiz compatibility.
- `/lesson/<slug>` content lesson pages (handled by `includes/pages/content-lesson-pages.php`).
- `/wp-json/ll-tools/v1/...` REST automation routes (handled by `includes/api/automation-rest.php`).
  - Includes status, wordset creation/reports/missing-meta/bulk-update/word-option-rules/review-notes/entity translations, and import preview/start/process/discard/result routes.
  - Word-metadata plan job create/status/process/discard/result routes are registered by `automation-rest.php` and implemented through its loaded `includes/api/word-metadata-plan-rest.php` job helpers.
- Native LMS foundation routes under `/wp-json/ll-tools/v1/lms/...` are handled by `includes/api/lms-rest.php`.
  - Teacher mutations require cookie authentication, a valid REST nonce, class-management capability, and exact class ownership before accepting a bounded frozen manifest.
  - Learner attempt routes re-check current class membership and the published revision on every request. Answer bodies contain opaque item/option/idempotency keys only; finalize derives and returns the server score.

# Flashcard widget architecture
## PHP controller
- `includes/shortcodes/flashcard-widget.php` builds categories and localizes deferred quiz/bootstrap data into `llToolsFlashcardsData`; a preselected shortcode no longer hydrates its category rows during PHP render.
  - Keep the bootstrap globals single-owner: `llToolsFlashcardsData` is localized once on `ll-tools-flashcard-audio`, while `llToolsFlashcardsMessages` is localized once on `ll-flc-util`. Startup consumers must declare the owning handle as a dependency; do not repeat the same large assignment on main or mode handles because a later copy also overwrites responsive runtime mutations.
  - Data includes category config, wordset scope, user study preferences, and mode UI labels/icons.
  - Editor Hub (`includes/shortcodes/editor-hub-shortcode.php`) reuses much of the same word payload shape and validation helpers for in-browser vocab editing.
- `includes/lib/flashcard-payload-materializer.php` owns the durable full-category protocol:
  - Rows live in `wp_ll_flashcard_payload_rows` (respecting the active WordPress table prefix) with the primary identity `(scope_hash, generation, row_kind, row_id)` and the page index `(scope_hash, generation, sort_group, row_id)`. Schema version publication requires exact required-column, primary-key, and page-index readback after `dbDelta()`. Activation installs the schema; later upgrades may run only from tests, CLI, cron, or a capability-bearing admin request, never from an anonymous page/public-AJAX request.
  - A canonical scope binds source and effective-isolation category identity, sorted wordset IDs, viewer identity, rendered locale, prompt type, option type, `use_titles`, and sign-language mode. Public data uses viewer `0` and is shared only when the category and all requested wordsets are anonymously viewable; private data is isolated by user ID. All scopes permit one wordset by default (filterable to a hard limit of 20), while public scopes retain a second one-wordset default/hard-three guard, with bounded category/wordset membership verification.
  - The dependency signature deliberately excludes the plugin release version and binds the table/payload/builder schemas, canonical scope, structural/content/category epochs, the specific-wrong-answer ownership generation/integrity marker, image-similarity threshold, and masked-proxy mode. Stored signatures from the pre-stable version-bound formula may be adopted only through the bounded recognized-version compatibility path; a payload-contract change must bump the builder schema. A signature change creates a new fenced generation, while an ordinary plugin release can reuse a current generation; readers never mix rows or cursors across generations.
  - Quiz hydration fails closed while the durable specific-wrong-answer reverse-owner map is unverified. A missing map or an exact legacy bare empty array may be promoted on the public hot path only after the existing bounded double existence probe proves that no source owner rows exist and the writer/source-epoch fence publishes a complete empty generation. Non-empty, dirty, or otherwise unverified maps remain rebuild-only; never trust legacy entries or perform a full public-request scan.
  - One worker lease advances a bounded keyset step: primary words default to 100, image-primary work defaults to 20, and prompt cards default to 5. Exact-owner global/scope leases are renewed around byte-bounded reads and writes, state publication uses generation CAS, and transient source/visibility failures remain retryable. Deterministic access denial may terminate the scope.
  - Stored payloads redact speaker user IDs before the database write. Individual rows default to a 512 KiB ceiling (1 MiB hard maximum), SQL chunks default to 1 MiB, and page reads select metadata before fetching only the payload rows admitted by both the row and byte budgets.
  - Completed scopes expire through the bounded recurring cleanup after 30 days without access by default; incomplete scopes expire after 7 days. Cleanup scans at most 20 state options and deletes at most 500 rows per scope per run. It first unpublishes the scope as `retiring`, clears queued rebuilds, and deletes only one captured immutable generation per pass; scheduled workers never recreate missing/retiring state, while a real foreground request may explicitly start a fresh generation. The same global-lease pass keyset-scans at most 100 primary-key metadata rows and may delete one exact generation older than 15 minutes when its coordinator option is absent, covering a former writer that lost its lease immediately after an INSERT without an unbounded anti-join.
- `ll_get_flashcard_payload_page` is registered for authenticated and anonymous AJAX:
  - Requests resolve the canonical category/wordset/presentation scope, accept only an allowlisted rendered locale, and cap `page_size` at 200. Returned pages are ordered keyset slices with `rows`, `next_cursor`, `complete`, `generation`, `total_rows`, `page_rows`, and `page_bytes`.
  - The HMAC cursor binds the scope hash, immutable generation, and last `(sort_group, row_id)`. Tampered cursors fail with `invalid_cursor`; dependency or generation drift returns `restart_required`, and the clients may restart once without combining generations. Each bounded page read holds and renews the scope lease from readiness recheck through payload validation/access touch so cleanup cannot retire its generation mid-read.
  - Cold/incomplete materializations return `cache_warming` with HTTP 429 and `Retry-After`. Anonymous requests retain their separate page budget and one-client in-flight lease. Signed-in progress is overlaid only on the response, never persisted into the shared materialization, and speaker IDs are redacted again at the boundary.
  - `ll_get_words_by_category` remains the bounded explicit-candidate compatibility route. A no-candidate legacy call may return only a complete one-page materialization; larger categories receive `paged_payload_required` instead of falling back to a full synchronous build.
- `includes/flashcard-shell.php` renders the shared overlay shell used by the
  public flashcard shortcode, offline app shell, and quiz-page/vocab-lesson
  popup bootstrap so those surfaces keep the same IDs, result
  controls, and repeat-button startup behavior.

## JS module map (`js/flashcard-widget/`)
- `main.js` - orchestrates quiz lifecycle, mode switching, settings UI, and
  session guards. A round is revealed only after its rendered media is usable;
  a failed target/prompt image retains the same round behind explicit Retry, while
  failed distractor images first receive one bounded refill from the already
  hydrated same-category option pool, excluding only the failed round-local
  IDs and without a network fetch or full-category hydration. Failed cards may
  be removed only when the healthy target and at least one other ready option
  remain; otherwise exhausted media waits retain the same round behind Retry.
  If the bounded refill cannot construct two options, restore the original
  option elements and reveal state before retrying their media; a partial
  one-card replacement must never become interactive. True first-build option
  shortages retain their minimum-options error. After
  an image retry, recheck the already-mounted prompt audio before considering a
  foreground remount. If the initial prompt and its replacement both report
  native audio errors within five seconds, retry once after 1.4 seconds on
  the same active round. Keep the original choices, prompt and score.
  A pending download does not qualify for this extra attempt. If audio
  remains unavailable with ready images, Retry explains the audio failure.
  A cross-origin prompt previously played by the vocabulary grid can be cached
  without CORS headers. If the anonymous media request fails with code 4,
  `retryWithNativePlayback` retries the identical URL in the grid's native
  playback mode. The repeat button uses its CSS animation without capturing
  samples. Keep the two-origin cache test in `quiz-results-repeat-restart.spec.js`
  free of request interception so Chromium can reuse the cached response.
- `state.js` - shared state container and constants.
- `audio-visualizer.js` - playback-scoped visualization. Stop, pause and replacement invalidate pending `AudioContext.resume()` continuations before they can restart animation; see `audio-visualizer-lifecycle.spec.js`.
- `selection.js` - category/word selection, prompt rendering, and star-weighted
  selection. Option preloads request only media used by the option type; an
  audio prompt must not make image/text distractors preload unused answer audio.
- `modes/practice.js`, `modes/learning.js`, `modes/listening.js`, `modes/gender.js`, `modes/self-check.js` - mode-specific flows.
  Listen checks the loader's scoped completion flag even for lessons with no
  playable rows. A streamed starter still needs its remaining pages. Category
  waits and media callbacks must match the active listening session and round.
  Once the loader exhausts retries, keep playing available words. At the end,
  Retry resumes the failed lessons with playback history and credit intact.
  After deduplication, ordinary Listen shuffles once per lesson. Weighted Listen
  adds a second copy of each starred word, then separates adjacent copies in
  one pass when another word is available. Rapid and exact curriculum launches
  retain their prescribed order. See `listening-sequence-weighting.spec.js`.
  Gender credits correct answers on tap and waits for the success chime to finish before starting the next prompt or showing results. Its quiz bar counts words that have met the current set's pass requirements, carrying completed words across batches.
  Self Check shows the saved translation alongside pictures when the lesson uses that presentation for prompts or answer choices. Shared-image cards show distinct meanings together. The recording and expected spelling stay in the answer flow.
  The shared reviewed Isolation reference lookup limits timed recall to one to three words in the reviewed spelling and pronunciation fields present. Selection planning, daily goals and quiz payloads use the same lookup.
  Practice chooses a gap of two to four distinct answered words for each miss.
  Fresh targets in other selected lessons, including the next batch, can fill the gap.
  The replay uses the original lesson and its pool of answer choices. A small pool can shorten
  the gap. See `practice-option-constraints.spec.js` for scheduling and selection scope.
- `audio.js` - playback + `selectBestAudio()` priority logic. Persistent feedback media errors/watchdog stalls reload the same element on the next answer gesture; one failure must never permanently silence subsequent rounds. The native recovery waveform test complements lifecycle mocks and does not establish physical-device audibility.
  - The two feedback MP3 files must preserve byte-range integrity through the origin/CDN. `media/.htaccess` disables gzip/Brotli transformation only for these files and sends `no-transform`; versioned feedback URLs avoid previously cached malformed ranges. Keep this runtime asset in release packages. `tests/bin/check-feedback-media-ranges.cjs` checks actual full/range bytes at an explicitly supplied URL; it is a read-only deployed check requiring the live-site runbook, not part of routine local browser tests.
- `loader.js` - wordset-aware preloading and cache management; no-candidate
  category loads drain signed immutable materializer pages, preserve the locale
  that rendered the page, retain loading across warming retries, and restart
  once on a stale cursor without mixing generations. Media `stalled` events are
  transient buffering signals rather than terminal preload failures, and an
  optional/reduced-data preload result must not overrule or delay creation of a
  playable mounted target-audio element when a quiz round decides whether its
  prompt is ready; the foreground target resource pass skips only its redundant
  audio probe and retains image preloading, and an audio retry remounts that
  foreground element instead of blocking on another background probe.
  A bounded Practice continuation keeps the already loaded same-category
  distractors from earlier batches so missed targets and bridge rounds can
  still use them. The loader keeps these choices separate from exact targets.
  On close, restart or mode change, `main.js` calls `cancelPendingLoads()` to
  stop queued requests, retry waits and background media work while preserving
  completed data for the same scope. Only the latest probe for a media URL
  can publish or evict its readiness result. A repeated cursor, inconsistent
  completion flag or generation change fails the load without caching a
  completed lesson. See `flashcard-loader-wordset-isolation.spec.js` and
  `quiz-results-repeat-restart.spec.js`.
- `options.js` - option count calculation and layout constraints.
- `cards.js` - card rendering and font sizing.
- `dom.js` - DOM helpers and progress UI.
- `effects.js` - confetti and visual feedback.
- `results.js` - end-of-quiz UI.
  Quiz menus and lesson follow-ups use the same Self Check eligibility check.
  A fully loaded selection needs a reviewed target in its original lessons.
  Deferred lessons, streamed pages and Practice samples can still have unseen
  targets. Keep the configured mode available without fetching additional
  words for the menu. See `lesson-mode-availability.spec.js`.
- `audio-visualizer.js` - listening visualizer and quiz playback buttons. Practice recordings use native media output. Button analysers may observe a captured copy or fall back to CSS and must never route the recording to the speakers.
- `category-selection.js`, `util.js` - supporting UI/utility helpers.

## Mode behavior (high level)
- Practice mode: standard multiple-choice quiz with adaptive option count.
  - Audio prompt preference: `question` first, then `isolation`, then `introduction` (set in `js/flashcard-widget/modes/practice.js`).
- Learning mode: guided introduction + mastery tracking.
- Frog Pond and Dragon Hatchery are online listening games. An owned lesson ID in wordset term meta `ll_tools_picture_games_starter_category_id` enables the pair from the catalog and child shortcuts. The two games share a bounded media plan for visible, caption-free pictures with practice audio. Use studied pictures once five qualify. For smaller pools, keep eligible studied targets and fill from the chosen starter, counting shared words once. On opted-in courses, old lessons without game settings qualify alongside Bubble Pop lessons. Explicit exclusions, private access, child restrictions and prompt conflicts still apply. This does not enable unrelated games or change course recommendations. Without an opt-in, Frog Pond follows the existing Bubble Pop and child starter rules and Dragon Hatchery stays out of the course catalog.
- Word Rush is an online Bingöl Merkez game. The Games card and `?ll_game=word-rush` start `LLWordRush.open` directly from `js/wordset-games.js`. The game loads its own paged deck in `includes/pages/word-rush.php`. Guests get a bounded public starter from the same Level 1 lesson window as Frog Pond. Signed-in learners use their own studied words first. Only an exhausted deck with fewer than six compatible pictures requests the starter. Deal the bottom two rows, choose the first target from them and introduce later pictures from below. Only signed-in Practice exposures earn family coins. Turquoise gems indicate the separate game score.
- Bingöl Merkez also has public Dragon Hatchery and Hungry Monsters cards in the online catalog. They use the existing guest or study launch endpoint and `ll_tools_bingol_picture_game_decks()` for the active viewer. Sample visible, caption-free Bubble Pop lessons, require published, reviewed audio and keep conflicts tied to the selected clips. Hungry Monsters is available from age four, including 5–9 profiles and four-year-olds identified by birth year. The standalone gender quiz retains its advanced quiz gate. Scored choices use the same signed-in practice tracker as Frog Pond. For Hungry Monsters, `ll_tools_bingol_monster_pool()` keeps distinct pictures and reserves both genders before the launch cap. Each round and replay picks three words per gender, honoring review priorities within each. Smaller pools need both genders and may differ by one card. Hungry Monsters teaches the dealt pictures in order with pointing and a single matching vowel cue. Recall accepts an answer as soon as the picture appears. It cancels the incoming animation and any remaining audio. Otherwise isolation plays first, followed by blue then pink, with each voice cycling through four takes independently. Both arrows appear after four idle seconds, with an optional reviewed ho/ha question. Correct feeding plays the munch, chime and narrator introduction in order. The blue monster rounds its mouth for a sustained “oh” and the pink monster opens wide for “ah”. Dragon Hatchery accepts pictured words without a gender, introduces a pair with the three-clip Learn sequence, asks the recorded question on each recall, adds eggs as recall improves, and hatches each after three correct answers. Both games load their Blender meshes and shared Three.js module at launch. The first question after each introduction draws uniformly from all visible unhatched eggs, including the previous target. Dragon Hatchery samples the Blender timeline in `scripts/dragon-hatchery/animation.py` at 24 fps for the scene and its fallback loops. Keep egg poses independent of the answer, and retain still poses for reduced motion. See `scripts/PRIVATE_GAME_DEMOS.md` for rebuilding. Keep these cards out of offline export. Only the remaining previews use `ll_tools_game_demos_allowed()` and the private section. Never send their links to guests.
  - Implementation: `js/flashcard-widget/modes/learning.js` + `selection.js`.
  - State highlights: `introducedWordIDs`, `wordIntroductionProgress`, `wordCorrectCounts`, `wrongAnswerQueue` (with `dueTurn`), `learningChoiceCount`, `learningCorrectStreak`.
  - Defaults: `MIN_CHOICE_COUNT` = 2, `MAX_CHOICE_COUNT` = 6, `MIN_CORRECT_COUNT` = 3.
  - `Dom.updateLearningProgress()` advances the existing fill during answer feedback by each first-try correct response's share of `MIN_CORRECT_COUNT`. The introduction fill tracks `AUDIO_REPETITIONS`. See `learning-set-rotation.spec.js` for browser coverage.
- Listening mode: audio-first playback with simplified UI and visualizer.
  - Implementation: `js/flashcard-widget/modes/listening.js` + `audio-visualizer.js`.
  - `css/flashcard/mode-listening.css` reserves the waveform, wrapped answer and playback controls before fitting the picture to the remaining row. Recompute from current layout through rotation, iframe resizing and image decoding. Keep the animated countdown within the waveform row. The playback strip uses a shared size and stroke treatment, with the standard star state. `flashcard-listening-layout.spec.js` exercises the complete player.
  - Prompt audio preference is isolation-first when available.
  - Uses study prefs (`llToolsStudyPrefs`) to honor star mode and fast transitions.
- Gender mode: adaptive grammar-focused rounds using wordset/category gender support flags.
  - Level 1 awards partial progress toward each word's pass requirement, including required recovery answers, and carries completed words across chunks. See `gender-mode-adaptive.spec.js` for browser coverage.
- Self-check mode: confidence-based review flow that feeds user-progress signals/recommendations.

# Admin tools and workflows
## Core Tools menu pages (files)
- Audio Processor: `includes/admin/audio-processor-admin.php` + `js/audio-processor.js`.
  - The wordset settings tool `audio-processor` in `includes/pages/wordset-audio-processor.php` shares these assets and save receipts. The frontend uses one-recording cursor pages and a wordset-scoped nonce, with editor and processor capability checks on the route and AJAX handlers. The wordset shortcut and opening progress share the wordset-scoped pending count, including duplicates. After the final Queue upload is confirmed, the frontend checks for earlier pending work and loads the first duplicate. A one-second notice precedes the automatic tab change. Manual navigation cancels it. Its shortcut sets `ll_ap_from=wordset` so X and Escape return via `ll_tools_wordset_home_return_url()`. Tools launches and direct links close to Word Set Tools. Split word preserves the launch context alongside the queue position. One next cursor page and its audio can preload as the full-screen editor opens the processed selection. Previous and Next revisit recordings from the current session in each tab without keeping their audio buffers. For corrections the editor restores the approved trim and options and uses the new `save_base` from the confirmed receipt. Skip and Delete clear history from the current position onward. `showFrontendLoading()` keeps the review layout and disabled actions in place during page fetch and audio decode. Play and Approve wait for the processed preview. Late thumbnails load independently. The editor opens with a scoped Queue plus Duplicates total from `ll_audio_processor_wordset_pending_total()` and counts only confirmed saves and deletes against it. Reprocess and missing totals use `ll_audio_processor_load_queue_counts` with one retry. `audio-processor-frontend.spec.js` covers the phone layout, progress, processed preview, and retry during subsequent work.
  - Its maintenance notice reads `includes/lib/admin-quiz-counts.php` cache-only: an exact, current per-viewer count or a translated preparing state. Cron keysets category eligibility with shared raw-item budgets, then draft/audio exclusions (at most 25 matching prompt-card references per turn), and performs the final count from complete IDs. The registered cron driver advances at most 20 separately checkpointed steps, checks a two-second deadline before starting each step, and stops immediately on failure/completion; direct worker calls remain one step. Unpublished words, audio changes and prompt-reference mutations also advance a count-only epoch, with a separate fallback if that epoch write fails. Source errors (including explicit incompleteness after a helper clears the SQL error), stale generations, lost ownership and failed checkpoints retain the last complete snapshot without presenting it as current; failed reads evict touched metadata/query caches before retry. Explicit Words filters remain synchronous. Snapshots expire after one hour; user deletion/site removal cleans only that scope, and revoked viewers cannot advance jobs. Plugin deactivation clears all argument variants of the admin-count, IPA and WebP-summary transports while retaining snapshots for read-triggered recovery; network deactivation iterates only the current network in bounded site-ID pages. `AdminQuizCountSnapshotTest` and `WordsWithoutQuizzableCategoryAdminTaskTest` guard parity and bounded preparation.
  - Tab badges use `ll_audio_processor_get_queue_counts()` for exact, localized totals through two current-user-scoped SQL aggregates without hydrating recordings. Queue and duplicate totals share the listing's candidate/classification helpers; failed aggregates retain an unknown badge. Paged AJAX results must never overwrite these totals with page sizes or lower bounds. Canonical guards are `AudioProcessorQueuePaginationTest`, the recorder-scope case in `SecurityHardeningRegressionTest`, and `audio-processor-queue-pagination.spec.js`.
  - Queue, duplicate, and reprocess tabs load 40 rows by default through a nonce/capability-guarded AJAX page, hard-clamped to 25-50 rows. Normal continuation uses a user/tab-bound HMAC cursor over `(post_date|post_modified, ID)` and returns the next `ll_ap_cursor`. Direct cursorless legacy links may use SQL `OFFSET` only through the filterable 5,000-row compatibility ceiling (50,000 hard maximum); deeper or invalid-cursor requests rebase to page one, while a valid signed cursor keeps keyset continuation beyond that ceiling. Keep selection page-local, preserve return tab/page after processing or splitting, and show loading/error/retry/empty states without hydrating the remaining queue.
- Audio Image Matcher: `includes/admin/audio-image-matcher.php`, `templates/audio-image-matcher-template.php`, `js/audio-image-matcher.js`.
  - Candidate images are paged (48 by default, 96 hard maximum), requests and mutations remain serialized, read failures expose loading/error/timeout/retry state, and assignment POSTs stay visibly saving until their authoritative response rather than timing out into an ambiguous duplicate write. Image choices are native buttons with keyboard/focus restoration; global used counts deduplicate canonical and legacy links and are refreshed for both sides of a rematch.
- Missing Audio report: `includes/admin/missing-audio-admin-page.php`.
- Recording Types admin: `includes/admin/recording-types-admin.php`.
- Bulk Translations: `includes/admin/bulk-translation-admin.php` (DeepL + dictionary fallback).
- Bulk Word Import: `includes/admin/bulk-word-import-admin.php` (Turkish casing support).
- Export + Import tools: `includes/admin/export-import.php` (separate admin pages for bundle export and bundle import; zip of categories + word_images + attachments). A `bundle_type=wordset_template` import always creates a private staging wordset and ignores bundled visibility; publishing that staging object is a separate manager action. This does not change `ll_tools_create_wordset_from_template()`, which is the distinct end-user destination-wordset creation flow. Legacy serialized meta from a bundle, import comparison, or undo snapshot must pass through `ll_tools_import_decode_legacy_meta_value()`; it permits scalar/array compatibility only and rejects objects/resources before comparison or before existing meta is deleted.
- Image Aspect Normalizer: `includes/admin/image-aspect-normalizer-admin.php` is sitewide media maintenance and requires `manage_options` for its menu/card/page, maintenance notice, taxonomy-row action, assets, and every AJAX route.
- Legacy example-sentence migration: `includes/admin/example-sentence-migration.php` may be started automatically on `admin_init` only for `manage_options` users. The admin request and its deduplicated cron continuation share a durable word/audio keyset state and one hard-capped work budget (50 rows by default, 250 max); source-read failures retain the exact cursor for retry, and the one-time completion marker is published only after the last complete batch. Never restore whole-site word or per-word recording hydration to this request path.
- Fix Word Images (legacy): `includes/admin/word-images-fixer.php`.
- Languages admin: `includes/taxonomies/language-taxonomy.php`.
- Word Audio Parent metabox: `includes/admin/metabox-word-audio-parent.php`.
- Word Option Rules: `includes/admin/word-option-rules-admin.php` (option conflict/group editing).
- For picture answers, saved word-pair blocks follow the effective answer image by attachment ID and, when available, SHA-256 of the attached file. The row builder includes the blocked image keys by recording type even when the blocked word is outside the current payload page. Quiz fallback selection still honors these image blocks.
- A `word_audio` post can store distractor word IDs in `_ll_quiz_blocked_option_word_ids`. The quiz checks these IDs and their exact picture identities only when that recording supplies the current audio prompt. Word Options pairs remain reciprocal. Editing recording exclusions invalidates the parent word's quiz payloads.
- Duplicate Category Words: `includes/admin/duplicate-category-words-admin.php`.
- Image Aspect Normalizer: `includes/admin/image-aspect-normalizer-admin.php`. Category bucket reads honor the non-image gate, then return a saved/forced canonical ratio directly; only unconfigured categories derive usage statistics. Failed canonical metadata reads must evict poisoned term metadata and avoid building fallback statistics. Usage/statistics builders prime word, image and attachment posts/metadata in chunks of at most 100, preserve public getters/filters, and never publish incomplete derived snapshots. Wordset catalogs use `ll_tools_get_category_aspect_bucket_keys()` to share one compact ten-minute detected-ratio snapshot across users with the same requested category set and statistics arguments. Caller visibility and configured ratio/image gates remain live; viewer rows and media IDs never enter that shared value. Authoritative aspect versions are read in batches of at most 100, synchronized with cached term metadata before statistics reads, and rechecked before publication, so old per-category caches cannot be relabeled with a new generation. Misses bypass per-category usage/statistics transients while preserving request/object caches and ordinary admin callers' persistent caches. The `detected_ratios` persistence-filter context uses category ID 0; expired `ll_tools_aspect_detected_` rows belong to the existing bounded maintenance job. `ImageAspectNormalizationEligibilityTest` guards this cache boundary.
- Image WebP Optimizer: `includes/admin/image-webp-optimizer-admin.php`. The global maintenance notice reads `includes/lib/webp-optimizer-summary.php` cache-only: a current complete per-viewer summary or pending state. Background image-ID pages (25 maximum per step) reuse the canonical item predicates and retain current visibility, lease ownership and exact checkpoint publication; scheduled delivery advances at most 20 steps and checks a two-second deadline between steps; an already-started step finishes. The summary has its own one-hour repair TTL (filterable from one minute to one day); the completed explicit optimizer queue is cached for two minutes. The explicit page uses bounded source reads and a resumable merge in `includes/lib/webp-optimizer-queue.php`. Preserve the bulk selection token while successful conversions shrink the live queue. See `ImageWebpOptimizerAdminTest` and `image-webp-optimizer-mutations.spec.js`. Source/privacy/config generations invalidate promptly, and per-item complete-read guards recover poisoned caches before retry. Canonical regression: `WebpOptimizerSummaryTest`.
- Category Video resolves exact, capability- and nonce-checked sources through `includes/admin/category-video-export.php` and `includes/lib/category-video-data.php`. Browser preparation and export are documented in [Category Video](docs/CATEGORY_VIDEO.md).
- IPA Keyboard admin: `includes/admin/ipa-keyboard-admin.php`.
  - Global review/validation notices share one aggregate driven by indexed review/positive-issue metadata candidates. Collapse only duplicate boolean flags; keep any matching validation-state row, distinct recording counts, published recording/parent checks, current parent-wordset membership and current viewer privacy. Do not restore three joins across every published recording or choose one arbitrary serialized state. `IpaKeyboardAdminAjaxTest` guards duplicate-row and private-wordset parity.
  - `includes/lib/ipa-keyboard-analysis.php` owns shared exact token/count/alignment and review-meta parsing; `ipa-keyboard-inventory.php` is always loaded for cron. Admin rebuilds, full grids and detached modals read the same whole-wordset symbol/letter-map snapshot. Recording pages are bounded (100 default, 250 maximum); registered cron delivery advances at most 20 steps and checks a two-second deadline between steps; an already-started step finishes, and direct calls stay one step. Dirty events coalesce and periodic refresh defaults to six hours. Compatible complete data survives retry; mode/language changes hide incompatible snapshots. Reviewed-only symbols, published-recording letter pairs, live manual maps and blocklists retain their distinct semantics. Canonical regression: `IpaKeyboardInventoryTest`.
  - Search, paging, tab changes, and wordset changes must wait for text/IPA, review-state, and internal-note drafts to settle in their original scope. Retain only the latest requested destination; a failed save keeps the draft visible and cancels deferred navigation. Deferred blur handlers must not replay an already settled save. Search reads use bounded deadlines, explicit read retry, and request/view ownership so a late response cannot replace newer results or keyboard state. Reopening a clean loaded tab retains its existing DOM. Canonical browser coverage: `transcription-manager-review-filter-regression.spec.js`.
  - Transcription Manager search/save responses stay bounded to their requested recording window, but their keyboard configuration must merge that window with the compact wordset symbol inventory and current aggregate recording counts so ordinary keys do not disappear between result pages. A dirty search row still saves before the detached word editor fetch begins, while the modal loading shell opens synchronously in the initiating click. That prepared shell has a bounded timeout which cancels only the modal token and restores access to the manager; it must not abort, retry, or duplicate the ambiguous save mutation. Text/IPA autosaves and review-state writes for one recording must not replace a row concurrently: accept an autosave response as the new saved baseline, preserve newer field values across review-driven row replacement, and serialize follow-up work. Word-level internal review-note saves are latest-value-wins across duplicate rows; callbacks attached to a replaced row must never erase newer visible note text or report a stale value as saved.
  - `ll_tools_ipa_keyboard_update_recording_fields()` returns its underlying `WP_Error` for write failures. Result-consuming helpers and AJAX handlers preserve that error and its HTTP status (busy saves 429, unverifiable saves 503); only invalid recording/scope data receives the existing 400 validation response. Search autosave displays the server message and retains editable unsaved inputs without advancing the saved baseline on failure. `IpaKeyboardAdminAjaxTest.php` checks the actual search-save handler and error statuses; `transcription-manager-review-filter-regression.spec.js` checks visible error details, retained edits, and later retry.
- Example Sentence Migration utility: `includes/admin/example-sentence-migration.php`.

## Audio workflow (end to end)
- Recording UI: `[audio_recording_interface]` uses MediaRecorder and category recording type targets.
  Recorder AJAX requests that depend on category configuration must carry the current wordset scope; strict preflight paths reject an omitted or inaccessible scope rather than substituting the default wordset.
- Bulk upload: `[audio_upload_form]` and `[image_upload_form]` allow admin uploads. Shared target-scope controls live in `includes/admin/uploads/upload-scope.php`; keep both forms on that renderer rather than duplicating wordset/category scope markup.
- New-word preparation receipts and text revisions live in `includes/lib/recorder-mutations.php`. Explicit recovery can replay a completed preparation response; ambiguous creation stays blocked and the browser can download retained audio locally. Check revisions before accepting unchanged or edited text.
- Processing: Audio Processor runs in browser, uses `lamejs` from CDN for MP3 encoding.
- Storage: `word_audio` posts store `audio_file_path` and `recording_type` terms; parent word published only when audio exists.

# Template override system
- Resolver: `includes/template-loader.php`.
- A candidate must be a readable file. If a template throws during capture, the caller receives the exception and retains its own output buffer. `TemplateLoaderTest` covers both cases.
- Search order:
  1. Child theme: `wp-content/themes/<child>/ll-tools/<template>`
  2. Parent theme: `wp-content/themes/<parent>/ll-tools/<template>`
  3. Plugin fallback: `templates/<template>`

# External dependencies and assets
- Feature-scoped CDNs (not global front-end): jQuery UI CSS (code.jquery.com), canvas-confetti (cdn.jsdelivr), lamejs (cdn.jsdelivr).
- DeepL API integration: `includes/admin/api/deepl-api.php`.
- AssemblyAI API integration: `includes/admin/api/assemblyai-api.php`.
- getID3: the shared audio analyzer isolates the bundled parser from WordPress core and serves upload validation, recorder validation and Speaking duration calculation.
- Media proxy may fetch remote image URLs via `wp_remote_get()` fallback.

# Contracts and invariants (do not break)
- Capabilities gate admin tools: use `view_ll_tools` or stricter.
- AJAX and POST handlers must verify nonces and capabilities.
- Slugs are public contracts: `words`, `word_images`, `word_audio`, `word-category`, `wordset`, `recording_type`.
- Auto quiz pages rely on `_ll_tools_word_category_id` meta and the generated `ll_quiz_page` CPT with `/quiz/<category>` rewrites; do not create ordinary child Pages for new quiz pages.
- Standalone quiz grids, native wordset hubs and signed-in Progress pages keep the remaining WordPress widget tags in a template until the first launch. `js/flashcard-asset-loader.js` activates them in dependency order. Progress loads the tracker with its localized settings immediately so a reload can retry pending answers. An embedded widget owns the popup and its settings in either shortcode order. See `FlashcardWidgetQuizPagesShellDedupTest`, `wordset-page-progress-loading.spec.js` and `quiz-popup-text-translation-options.spec.js`.
- Learning-mode round/queue state belongs to the browser runtime. Learner exposure, outcome, and mode-completion events are persisted through `js/flashcard-widget/progress-tracker.js` and `includes/user-progress.php`; keep transient round control separate from durable study/progress and LMS attempt state.
- Word publish guard depends on `ll_tools_get_category_quiz_config()` and `ll_tools_quiz_requires_audio()`.
- Use `ll_enqueue_asset_by_timestamp()` and `LL_TOOLS_BASE_*` constants for paths/URLs.
- Template overrides must follow the resolver order in `includes/template-loader.php`.
- Wordset scope is strict: learn/practice/listening flows must never mix words or audio across wordsets; ignore stale AJAX responses from prior wordset/session contexts.
- Wordset isolation is canonical: when code crosses from wordsets to categories, resolve through the effective wordset/category helpers instead of assuming legacy global category ids still apply.
- Wordset-page activity launches and recommendations must enforce a hard minimum pool of 5 available words (after applying session/category filters); do not launch or suggest an activity below that threshold.
- Broad or progress-filtered logged-in wordset selections, explicit signed-in category launches, and full-scope wordset fallbacks must launch through the same bounded server plan and candidate-specific hydration. Progress-table Select all passes the fetched canonical IDs as an exact, bounded candidate scope so the planner preserves that snapshot after intersecting it with current renderable membership instead of querying progress again. A successful plan preserves every matching ID across capped, category-aware transport chunks; Practice, Listen, and Self Check compose those chunks into one logical session, while an impossible sparse layout returns the typed fail-closed error instead of a partial plan. Direct words reserved only as specific wrong answers remain support rows for option payloads but must not enter plan target membership; a prompt card that canonically answers with the same word remains a valid generic target, but Gender requires direct published-target provenance because its runtime rejects prompt/support rows. Keep planning nonce- and wordset-access protected and exact for `new`/`studied`/`learned`/`starred`/`hard`; hydrate only the current chunk; require Practice/Listen/Learning option pools without applying that distractor invariant to Self Check or Gender; hand verified candidate rows directly to the runtime without refetching them; preserve cumulative score, progress, replay queues, and logical category scope across automatic continuations; emit completion once after the final chunk; and fail closed without leaving the popup loader busy when planning or hydration is rate-limited.
- Treat a Progress Select all launch as one single-flight operation through exact-ID acquisition, planning, bounded hydration, and commit. Reuse a complete signature-matched filtered-page ID snapshot, invalidate it on every analytics refresh and progress/star mutation, actively abort the current ID/plan/hydration request on dismissal or scope change, and token-fence all continuations. Duplicate mode clicks must not start parallel requests, and a failed unchanged operation must leave the selection intact behind one inline Retry state. For Learning, build only presentation- and aspect-compatible 8-15-word chunks with no more than eight categories, prefer a 12-word maximum for large scopes, use 13-15 only when a valid 8-word split is impossible, preserve separate exact-target and compatible-filler identities, allocate shared fillers across compatibility groups before committing chunk ownership, and advance later chunks explicitly from results rather than through automatic continuation.
- Vocab-lesson prompt-card mode detection must use the capped ID-only summary path; full prompt-card rows belong in the deferred grid request, not the initial lesson template render.
- Wordset-page chunking must preserve full coverage of the filtered word pool and distribute words across server-planned transport chunks without duplicates or dropped leftovers (use balanced chunk sizes instead of creating tiny tail chunks that strand words). Keep each category-owned queue contiguous and order owned queues largest-first. Ordinary category launches order runnable chunks by fewest represented categories, then fullest word count, then stable original order to reduce initial serial requests. Progress launches shuffle eligible IDs before chunk formation and shuffle validated chunks within mode priorities. Learn still starts with least recently seen targets and Gender retains its level sequence. Filtered bounded Practice, Listen, Self Check, and Gender sessions retain their filter label and full logical total across hydration boundaries. If full coverage cannot also satisfy the minimum round size and hard category cap, reject the plan explicitly. Practice, Listen, and Self Check request valid chunks serially just in time, append each verified candidate payload without reinitializing the active runtime, suppress intermediate results/actions/completion events, and retry a failed unchanged chunk without advancing. Closing the widget, replacing the launch, or switching mode must generation-invalidate both queued and in-flight continuation work before the replacement mode can render. Self Check must score a same-image word once even when its image group crosses a transport boundary. Gender planning owns every eligible selected ID exactly once, groups by effective starting level, round-robins populated Level 1/2/3 queues, caps Level 1 at 10 and Levels 2/3 at 15, checkpoints Level 1 at results without emitting logical-session completion, and automatically advances Level 2/3; the full bounded Gender selection completes exactly once. Newer browser Gender progress may re-bucket a stale server hint but must remain inside the immutable logical scope and cannot drop or duplicate the word. Learning retains explicit results-stage continuation and each deliberately separate pedagogical set completes independently. No mode may refetch a successful chunk or flatten category IDs into one all-category hydration request.
- Flashcard options in practice/learning must never include a conflicting pair (same `option_blocked_ids` pair, same image identity, or linked `similar_word_id`).
- A rendered Practice round whose distractor images fail must make at most one
  automatic refill from its already-hydrated same-category reserve, keep the
  selected target and progress counters unchanged, and exclude the failed IDs
  only for that refill. It must not refetch or mutate the bounded payload.
  Failed refill construction restores the original cards with their handlers;
  exhausted replacement images keep their replacement cards. Both require
  explicit same-round media Retry rather than a terminal option-count error.
- Learning-mode bootstrap should introduce a non-conflicting initial pair when possible so the first round remains distinguishable.
- Keep flashcard row payload fields stable (`image`, `similar_word_id`, `option_groups`, `option_blocked_ids`, `option_image_hash`, `option_image_hash_threshold`, `option_similar_image_allowed_ids`); option safety depends on them in both `ll_get_words_by_category()` candidate responses and materialized pages.
- Learning mode options are built from all introduced categories, so conflict filtering must be evaluated against all currently chosen options (not just the target).
- If conflict filtering leaves fewer cards than the desired option count, keep conflicts blocked (do not force-add conflicting cards).
- All admin and public UI strings should remain i18n-detectable (Loco Translate compatible): wrap PHP/template strings in WordPress i18n helpers using `ll-tools-text-domain`, and pass JS UI copy through localized data/messages instead of hardcoded literals.
- Tier-2 public UI translations are tracked through `languages/tier2-public-ui-sources.php`, the generated `languages/tier2-public-ui-strings.json` manifest, and `scripts/check-public-i18n.php`; mixed-purpose source files must use named PHP symbols or strict anchor-bounded semantic regions so source movement cannot silently add manager/admin strings or remove learner strings.
- Core full-locale readiness starts with the non-mutating `php scripts/check-i18n-source-pot.php` gate. A matching PO/POT count is not sufficient: the checked-in POT must match the canonical gettext keys and normalized source-reference sets extracted from current source, each configured core locale must cover that fresh POT, and its MO plus l10n PHP artifacts must match the PO before the catalog is called current. Line-only source movement matters because public-manifest selection joins POT references to current source function boundaries.
- Wordset/category/lesson content labels that vary by site UI language use locale-keyed entity translation maps in `ll_tools_entity_translations`; bulk reads/writes go through `/wp-json/ll-tools/v1/wordsets/{wordset}/translations`.
- Generated HTML for anonymous public pages and dictionary pages uses a private per-site directory. Cache invalidation stays database-backed so workers with separate temporary directories observe the same generation. Dictionary writes also check the exact builder lease. Retiring old uploads is separate from private cache readiness. See [private cache rollout checks](docs/PRIVATE_HTML_CACHE_ROLLOUT.md).
  - For large catalogs, use `catalog=categories` or `catalog=lessons` and `after_id` on GET. Each page reads up to 100 rows plus one lookahead ID. Use `include_after=false` for the write receipt alone. See `docs/REST_AUTOMATION.md` and `AutomationTranslationLessonLookupTest`.
- Public language-switcher choices are nonce-protected POST forms, never crawler-discoverable `ll_locale`/`ll_locale_nonce` links. Preserve signed GET handling only for inbound compatibility and clean redirects; do not reintroduce state-changing locale URLs into cacheable public HTML.
- Public static caches must exclude logged-in users, wp-admin, admin-ajax, REST/API, POST requests, preview/customizer requests, error/redirect responses, and any request carrying `ll_tools_auth` or `ll_tools_auth_feedback`. Front-end auth/feedback responses are private `no-store` pages and must bypass both public-cache reads and captures; the exact one-shot `ll_category_search_recovery=1` request has the same read/capture/downstream-cache bypass so it can mint a fresh search payload before the browser removes the marker. Anonymous baseline cache keys may still normalize unrelated noise such as `ll_locale_nonce` and `ll_wordset_back`.
- Password-protected dictionary entries and lesson/page HTML never enter shared public output, even for a visitor with a valid unlock cookie. Explicit staff dictionary editing remains separately authorized. Security-schema upgrades remove only matching generated cache files and do not mark migration complete while old files remain. Public rebuild leases use atomic insertion, exact-byte takeover/release, and scoped generation validation on both publication and reads. Cold losers may use a bounded opt-in wait, disabled by default; no worker-saving claim follows from writer locking alone.
- Public-cache publication and reads coordinate through 256 stable file-lock stripes: writers hold a nonblocking exclusive lock through final validation, rename, and exact-payload cleanup; readers require the matching shared lock. Never unlink active lock sidecars during purge or create one lock file per public query. Failed invalidation or uncertain stale-file cleanup quarantines reads until a successful full purge; stale workers must not clear a successor's quarantine or delete its output.
- Public password exclusion must be byte-exact before SQL aggregates, limits, and duplicate selection: use `OCTET_LENGTH(post_password) = 0`, not collation-sensitive `post_password = ''`, which can admit spaces-only passwords. Raw PHP guards likewise must not trim the password.
- Recorder prewarming is bounded background work, never an unbounded page-render scan. Identical no-progress scans back off before a longer pause; foreground recovery may proceed independently. Upgrade scheduling keeps a durable exact-owner checkpoint, walks recorder users by ascending ID rather than offset, retains failed child work, and acknowledges completion only after a durable completed state. Recorder shortcode summary hydration preserves its focused native link.
- Word Options autosave tracks failed dirty scopes separately from queued edits: a sibling scope may save, but global Saved requires all work acknowledged. Failed work needs explicit Retry and navigation protection. Dictionary read deadlines include body parsing, and dictionary/Line-Up terminal read failures expose localized independent recovery without replaying uncertain relative mutations.
- Public static cache writes must keep the configured max-byte guard, and MISS responses should not receive public cache headers until storage succeeds.
- Public-cache disk lifecycle lives in `includes/lib/public-static-cache-lifecycle.php`.
  New files use `files/<hash-prefix>/`; exact-key legacy reads remain available
  during bounded physical adoption. Non-autoloaded inventory and temporary-file
  journals support keyset cleanup without public directory enumeration. Default
  targets are 256 MiB/10,000 entries, seven-day obsolete retention and one-hour
  abandoned-temp retention, configurable with `ll_tools_public_static_cache_gc_limits`.
  Each worker admits at most 100 inventory rows, 1,024 legacy visits, 32 MiB of
  signature reads and one second of work (an admitted syscall can finish later).
  Current-generation usable fresh/stale content and uncertain/oversized files are
  protected, so these are soft targets. Reclamation holds the shared publication
  stripe and an authoritative rebuild lease; failure or quarantine never becomes
  permission to delete. Explicit purge covers both layouts but retains its
  synchronous security semantics. The dictionary cache uses a separate lifecycle.
  Individual cleanup I/O failures persist exponential backoff on their inventory
  row (30 seconds up to one hour), then advance past unrelated keys. Unknown
  temporary names stay protected without pinning the cursor. Retry persistence,
  lease or checkpoint failure still stops safely; publication-journal repair
  keeps its existing recovery contract. Fresh publication replaces retry state.
  Deferred counts and the earliest due retry persist through the final empty
  batch, so cursor wrap cannot hide pending retries or schedule them hourly.
  - Static variants are finite: locale already varies the key; wordset/vocab routes ignore unused display selectors, and content lessons add only canonical interlinear/sources views. Nonempty book sections, extension-defined selectors, nonscalar values, or selectors over 128 bytes bypass static files. Both misses and these dynamic fallbacks share atomic cross-key client/site cold-work admission; completed, stale, and waited responses spend no budget. A refusal releases its exact rebuild owner, serves a safe stale result if available, or returns no-store HTTP 429 with `Retry-After`. Preserve normal crawlable cached routes. `PublicStaticCacheTest` guards variant bounds and admission.
  - A request with a validated `ll_tools_content_route_get_redirect_url()` target bypasses static HTML lookup and cold-miss admission before the existing canonical redirect callback runs. Legacy redirects cannot populate HTML, spend cold-build quota or acquire rebuild leases; an old legacy-path cache file must not suppress the redirect. Existing locale/recovery/auth guards remain first, and canonical pages retain normal cache admission. `ContentRoutesTest` covers exhausted budgets, stale legacy HTML and nonredirect/access guards.
- Anonymous public AJAX surfaces that can rebuild expensive payloads should be cache-aware and resource-guarded: preserve cheap cache hits, but throttle or cap cache misses and oversized batch requests.
- User-study progress-event, goals, recommendation, and analytics mutation collections must pass byte/count/shape admission before JSON decoding, ID mapping, or downstream queries. Oversized mutation input is rejected instead of silently truncated; stored-state sanitizers and the offline progress-snapshot read-scope cap remain separate defense-in-depth/compatibility boundaries.
- Schema installers for offline sessions, learner progress, dictionary lookup, wordset category search, image matching, LMS assignments, grade delivery, and Google Classroom connections may run only during activation, tests, WP-CLI, WP-Cron, or a capability-bearing wp-admin request. A public page, REST request, or public admin-ajax request with a stale/missing marker must fail closed and coalesce a repair through `includes/lib/schema-maintenance.php`; every later repair rechecks its marker behind an expiring exact-owner lease before issuing `dbDelta()` or `ALTER`, and only that exact owner may release the lease. The flashcard payload table retains its equivalent subsystem-specific admission and exact-owner schema lease.
- The one-time dotless-i `recording_ipa` correction may be scheduled from `init`, but it must execute only as leased WP-Cron keyset batches with a durable cursor. A batch schedules coalesced wordset IPA-map rebuilds; public initialization may not scan or update recording metadata or rebuild whole-wordset aggregates.
- Expired-transient maintenance must remain database-only and cron-only: when an external object cache is active, skip general cache-transient rows but retain the audited direct-`wp_options` atomic guard namespaces; otherwise use the full audited LL-owned cache/rate-limit allowlist. Keep the five-minute grace and hard 200-row/two-second caps, conditionally recheck the exact timeout during pair deletion, require an expired embedded timestamp for direct lease rows, and schedule one coalesced continuation when bounded work remains. Emit aggregate counts/namespaces/bytes without transient keys or values. Timeout-only rows are eligible; active pairs, value-only rows, non-LL transients, and persistent options/jobs are not.
- Named performance profiles own one manifest/history/report tuple. `LL_PERF_SKIP_SEED=1` is read-only and must fail unless the stored fixture version and `canonical-json-v1` checksum match the selected manifest. The parent passes the small stored-fixture JSON to the verifier as an explicit argument because WSL-to-Windows-PHP stdin is not a reliable UTF-8 transport. The child E2E runner must preserve every parent-set locked `LL_E2E_PERF_*` value across env-file loading.
- Pasted bulk word and prompt-audio imports are synchronous small-batch tools: keep both the raw-byte and actionable-row ceilings in place, and use a durable job instead of raising those limits for large imports.
- The legacy `word_english_meaning` translation migration uses an ID keyset cursor and bounded repeat submissions; do not replace it with an all-post migration query.
- The wordset-isolation migration is a forward-only durable state machine in `includes/wordset-isolation.php`: migration version 5 deliberately replays sites already marked by the former version-4 one-request migration, then advances through words, standalone images, wordsets, option rules, lessons, users, and finalization with keyset cursors and a fenced lease. Checkpoints use exact persisted readback/CAS; category and image copies require complete owner/source metadata readback; users use compare-and-swap writes; source words with no wordset are counted and skipped without blocking progress. Category normalization is mode-specific: explicit `word-category` writes keep valid owned assignments independent; a `wordset` assignment expands existing source families only into actually added wordsets and leaves deliberately empty unchanged scopes alone; migration retains complete source-by-wordset expansion. Legacy or out-of-scope rows remap across the active wordsets. Before any user-meta write, preflight every referenced category mapping in selected categories, goals, category progress, prompt-card progress, recommendation queues, last activity, and recommendation deferrals. Global ignored/placement goal lists are category-family data, not preferred-wordset Cartesian scopes: owned IDs validate only in their owner scope, while legacy unowned IDs validate the exact already-materialized family expansion that the bounded goals sanitizer will persist. Category and prompt-card progress map current terms only through one complete owner/source target. A category confirmed deleted by a complete taxonomy read may retain its historical entry byte-for-byte only when its wordset still exists and no category-family termmeta row survives; a lookup error or any family row remains fail-closed. A current category-progress row whose source is confirmed deleted and whose stale stored wordset has no surviving family target is rebound only to that category's verified current owner; the migration preserves its category and metrics instead of creating an empty target or leaving runtime normalization fail-closed. Migration-specific category-progress repair clears and rechecks the progress source-error channel around production normalization, so an incomplete read can never turn a populated store into an accepted empty write. Deferrals retain bounded session word IDs so category remaps can re-key their activity signatures; migration drops only older category-changing deferrals that lack those IDs and therefore cannot be re-keyed exactly. Refresh the lease immediately before publishing the target marker, and publish it only after the final replayable checkpoint succeeds. `admin_init` may only queue bounded cron work; operators resume/retry through the admin notice or `wp ll-tools wordset-isolation-migrate`. Background option-rule repair rejects serialized stores larger than 512 KB; only explicit CLI maintenance may opt into whole-store repair with `--allow-large-option-rules`. Never restore the old one-request full migration.
- Recommendation queues and last activities are bounded, regenerable scheduling hints. Their shared production/migration classifier drops the whole activity only when any referenced category term is definitely absent; lookup errors and all-live activities retain the complete fail-closed mapping check. Queue inspection stops at the sixteen-item schema ceiling: an oversized stored bucket is preserved for diagnosis, returns an empty runtime view for regeneration, and fails migration preflight. Runtime self-repair uses exact-value CAS with user-meta cache eviction and bounded rereads so a concurrent refresh wins; migration re-preflights the exact write baseline and treats any later classifier or complete-remap failure as a hard user-phase failure. This exception must not spread to durable progress, prompt progress, goals, or deferrals.
- Specific-wrong-answer reverse ownership is a durable materialization, not an on-demand full scan. Readers may use it only when payload generation, source epoch, and integrity marker agree. Mutations publish behind the dirty-token CAS fence; stale or incomplete state fails closed and schedules the bounded ID-cursor rebuild. A fresh site may publish an empty map only after repeating the bounded existence probe inside the writer fence.
- Missing or invalid normal-page recommendation queues hydrate category payloads from the materialized wordset category-ID scope in a 12-category window, hard-capped at 24, rotated from the last logical recommendation anchor. A usable existing queue skips that work; incomplete scope, goals, order, or category-build reads must not write a replacement queue.
- Every isolation-migration batch must defer category-generated-page maintenance, discard only the IDs it queued, and preserve any enclosing deferral scope exactly. Only after the completed checkpoint is durably readable may finalization CAS-persist a new migration-owned generated-page reconciliation generation. Its locked coordinator pre-arms retry transport, waits for pre-existing workers, tags complete cursor-zero bounded quiz/vocab passes, repairs stranded child events after locks clear, and retains intent until both exact passes complete. Completion never clears the shared untagged pre-armed event, which may safely no-op or transport a concurrent newer generation; `admin_init` may restore missing transport while intent remains. Never replay immediate whole-wordset vocab counts from the migration loop.
- Search maintenance has an opt-in managed-worker mode: public searches never advance a build or enqueue maintenance when `ll_tools_wordset_category_search_background_only` is enabled. Install the independent bounded `wp ll-tools wordset-search-worker` schedule before enabling it. Ordinary word changes invalidate result caches and refresh only their exact word rows under the current generation and owner lease; cold, contended, failed or incomplete scopes retain bounded rebuilds. See [WORDSET_SEARCH_MAINTENANCE.md](docs/WORDSET_SEARCH_MAINTENANCE.md) for fencing, deployment and recovery.
- Wordset main-page category search reads from the durable `wp_ll_wordset_category_search` materialization and stays scoped to allowed categories. Schema v3 keys rows by a durable build generation; expired-lease takeover atomically rotates that generation, readers expose only the completed published generation, and old generations are removed in bounded chunks, so a stalled stale write can never clobber visible replacement rows. Builders advance with an ID keyset in bounded batches, cap source text before PHP hydration, chunk relationship reads and byte/row-limited inserts, renew an exact-owner lease before writes, back off transient failures, stop deterministic failure loops, and publish completion only for the same dependency signature and generation. Dedicated source epochs proactively queue rebuilds for published word title/status, current/legacy translation, and direct wordset/category membership changes: complete scopes schedule only known wordsets, while incomplete scope advances the global unknown source generation and a generation-fenced keyset scheduling sweep that never loads every wordset ID in one request. Category deletion resolves its bounded former published-word set to affected wordsets; an unused/non-word category is a no-op, while oversized or failed scope resolution uses the unknown-source sweep. Plugin updates, category label/parent edits, audio/transcription/review edits, generic quiz epochs, and broad category/wordset cache epochs do not invalidate this materialization. Queries chunk category/image/detail hydration, preserve locale-independent diacritic matching and flat direct-category assignment, and return a retryable preparation state until the generation is complete; the frontend must retain provisional matches plus loading/error state and an explicit Retry control rather than treating preparation failure as no matches. Each request has a configured 10–15 second timeout inside the overall 120-second foreground preparation window, so a stalled transport enters the bounded retry/error path instead of shimmering forever. Automatic foreground durable-preparation retries stop when a result navigation or page hide makes them irrelevant, and pause while a flashcard launch owns the global loader; an unresolved query may resume after that popup closes. On HTTP 403 or 410, the browser fetches the same-origin wordset page with the exact `ll_category_search_recovery=1` marker and replays the active query at most once after renewal. Read only the inert `data-ll-wordset-page-search-credentials` JSON emitted by the authorized main view and verify its wordset ID before adopting the nonce and token. Public static cache must bypass reads and captures and emit private/no-store headers on recovery loads. Manual recovery retains the one-shot reload, and the browser strips only that marker with `history.replaceState` after the fresh page loads. Deleting a wordset immediately removes its state, lease, source epoch, and rebuild event, then removes durable rows in bounded continuation batches. Staff-only pending-transcription search remains a separate lookup requiring at least three characters: it first selects capped published word IDs in the wordset, then capped published `word_audio` IDs, and only then performs the unindexed text comparison. It may identify matching word/category cards but must not expose transcription text or enter anonymous shared caches.
  - Local/category-shell matches are provisional while that durable query prepares. Keep those cards visible and usable throughout index warming and retry state; only the brief synchronous filter transition may fade them. A slow or retryable durable lookup must never blank already-matched cards.
- Anonymous flashcard and dictionary cache misses use the atomic counters and expiring client leases in `includes/lib/public-ajax-resource-guards.php`; do not replace them with transient get/increment/set admission. Flashcards preserve the 1,000-ID session compatibility ceiling but bound raw candidate parsing, charge candidate scopes in 100-ID units, admit at most two uncached builders per client, and serialize public multi-category frontend hydration while retaining the popup loading state across bounded warming retries. Dictionary live search takes its same-query build lock before charging the client budget, briefly waits for the winning cache builder, admits at most two distinct cold builders per client, and returns a retryable warming payload while retaining the loading state. Before any public dictionary query argument is unslashed, normalized, cached, admitted, recursively traversed, or expanded into SQL, `q`, scope, page, canonical/legacy letter, POS, source, dialect, and canonical/legacy entry ID input must pass hard-clamped raw-byte, value-byte, cardinality, and shape limits. Only scope/POS/source accept bounded multi-values; scalar arrays are rejected. AJAX rejects invalid arguments and ordinary GET/static-cache normalization drops them to safe defaults. Cache hits bypass the cold-build guards.
- Frontend login, learner registration, username suggestion, offline login, offline sync, and offline logout share fixed-window atomic admissions; do not restore read/increment/write transients. The first weighted reservation uses an atomic `INSERT IGNORE` rather than `add_option()`, so a losing creator can only conditionally increment the winner and can never overwrite it. If zero-counter cleanup deletes the row between observation and increment, admission retries that missing-row creation once; every SQL error fails closed. Successful authentication or logout refunds only its own reserved unit, never the whole shared-IP bucket, while failed and malformed attempts retain their charge. Offline sync and logout reserve the stable IP scope first; only a well-formed bearer envelope may then reserve the stable parsed user/session scope, so changing only the secret cannot evade admission and malformed envelopes cannot create token rows. A later-scope rejection refunds the exact earlier reservation and removes its zero-valued counter/timeout pair without deleting a concurrent increment. Logout performs this admission before session authentication and returns only generic rejection details plus `Retry-After`. Authentication identifiers and passwords are byte-bounded before hashing; registration bounds the raw username to 60 bytes and raw email to 100 bytes before sanitization, validation, or database lookup; and username suggestions check one bounded candidate set instead of issuing thousands of collision queries. Redirect feedback is normalized and byte-bounded. Generic rejected-request feedback reuses one stable token per client/form/locale/window and remains readable by every outstanding redirect until expiry, while ordinary per-request feedback remains one-shot. Lazy wordset-card and public vocab-grid cold misses likewise reserve both scopes atomically, reject oversized raw ID lists before `wp_parse_id_list`, and release build locks only with the exact lease token that acquired them.
- After nonce and broad endpoint-capability admission, admin selected-row inspection endpoints must reject oversized or malformed raw ID collections before unslashing, integer normalization, per-post capability checks, post hydration, or taxonomy reads. The common-category and Word Audio bulk recording-type state endpoints accept only positive integers or canonical digit strings and use hard-clamped value-count, per-value byte, and total raw-byte ceilings; do not rely on the browser list table to bound them. A taxonomy read failure for any eligible selected row invalidates the whole state response rather than making a partial intersection or false uniform set authoritative. Their browser loaders coalesce duplicate opens, abort a superseded request when possible, require both the request generation and current selected-row signature before applying common-state or replacement controls, and leave category/replacement controls neutral and unavailable after a failed read.
- Full-category flashcard reads use `ll_get_flashcard_payload_page` and `wp_ll_flashcard_payload_rows`; do not restore a no-candidate `ll_get_words_by_category` whole-category build. Preserve the canonical scope, schema readback, exact-owner leases, generation/signature fences, byte-bounded persistence, signed keyset cursor, locale switch/restore, at-rest speaker redaction, response-only progress overlay, and bounded stale-scope cleanup as one protocol.
- Cacheable anonymous dictionary URLs are deterministic by site-default locale. Browser/cookie-negotiated non-default dictionary traffic must bypass edge caching with no-store headers instead of varying `/sozluk/` by `Accept-Language` or `Cookie`.
- Public dictionary requests should canonicalize noisy browse state early, including dictionary front pages that are excluded from static HTML caching: `ll_dictionary_entry` wins over letter/browse state, `letter` collapses to `ll_dictionary_letter`, internal navigation/auth args such as `ll_wordset_back` and `ll_tools_auth` are stripped from public URLs, and private wordsets/entries must not leak through AJAX or direct-detail fallbacks.
- Public dictionary result cards must batch linked-word counts for the bounded visible entry IDs; keep full linked-word previews separate and capped rather than adding per-entry count queries to page hydration.
- Custom STT endpoints must stay wordset-scoped and validate both saved and request-time URLs against private/reserved hosts or resolved private IP ranges before proxying. Hosted audio reads are bounded before and during file access: the default limit is 10 MiB, the filterable hard ceiling is 25 MiB, and an oversized body returns `stt_audio_too_large` with HTTP 413. Remote response bodies use WordPress HTTP `limit_response_size`, default to 256 KiB, and hard-cap at 1 MiB; cap-reaching, content-length-oversized, truncated, or invalid-JSON responses fail closed. The bounded legacy plain-text response remains opt-in only through `ll_tools_remote_stt_allow_plain_text_response`.
- Automation REST write endpoints must keep server-side throttles/caps, serialized resource guards for expensive writes, and durable result payloads; callers should not be trusted to self-limit bulk mutations on a live site. The legacy raw-account-password Basic compatibility path bounds header/username/password bytes before Base64 decoding or hashing, then reserves a coarse canonical direct-peer allowance and a peer-plus-normalized-login allowance, so oversized input and rotating usernames cannot bypass admission. Successful authentication refunds both reservations; failures remain generic, and exhaustion emits HTTP 429 with `Retry-After`. The raw fallback runs only for WordPress's parsed LL Tools REST route. The REST server clears the anonymous user cached during bootstrap, and the authentication hook resolves the user again so core cookie and application-password handling can succeed before raw admission. A valid raw password can still succeed when core rejected that credential as an application password. Nested authentication must preserve the outer attempt's reservation, error, and mode. Release the re-entry guard in `finally`.
- REST word-row discovery must page IDs before row hydration. `missing-meta` uses bounded candidate offsets, broad bulk updates persist `scan_after_id` in resume state, and `/report` returns page-scoped counts while the CLI remains the explicit full-report surface. `/report-summary` calculates coverage with aggregate SQL rather than materializing the wordset. Review-note reads default to 100 and cap at 250 rows with deterministic title-plus-ID ordering and continuation metadata. Interlinear list reads default to 50 and cap at 100 rows across both supported post types with one global offset; list responses omit heavy payloads by default, while a specific-lesson read includes its payload unless explicitly disabled. Both list families accept legacy offsets only through the filterable 5,000-row compatibility ceiling (10,000 hard maximum), return HTTP 400 above it, and expose `max_offset` plus `offset_limit_reached` when a caller must narrow its filters.
- Site Sync snapshots are always bounded: omitted, zero, or negative `per_page` values use the 100-row default, positive values are capped at 250, and every response carries continuation metadata. Transcription pages select recording IDs directly through the wordset relationship, and metadata pages hydrate only the requested word page. The Site Sync admin may assemble a complete comparison only by iterating those bounded pages; do not restore an unpaged REST or database-hydration path.
- User-study bootstrap and HTTP responses defer word rows by default. The compatibility word-fetch endpoint requires explicit candidate IDs (maximum 200) across at most three categories; raw scalar/array inputs must be truncated before parsing. Analytics word hydration separately defaults to and hard-caps at 250 rows when words are requested; a missing or zero limit is not an unbounded opt-in. Progress reset discovery advances in 500-ID pages (hard maximum 1,000) and deletes stored progress in 300-ID chunks. Preserve these bounds when adding reset or analytics callers.
- Treat REST automation as the control plane and server-side jobs/WP-CLI as the execution plane for heavy bulk work. New operations that touch hundreds of records and perform expensive validation, media handling, taxonomy repair, cache rebuilding, or cross-post recomputation should expose dry-run/readback/status/result surfaces and process bounded chunks with durable cursors instead of relying on one long synchronous HTTP request.
- Import confirmation always enters the durable import job, including direct admin-post submissions; do not restore the legacy synchronous full-zip fallback.
- Recent Imports is a bounded summary surface: cap displayed categories and matching lesson links, and include wordset constraints in the lesson query rather than filtering an unbounded result in PHP.
- Offline export/sync payloads must preserve wordset scoping, quiz configuration, media proxy expectations, and prompt-card metadata needed by the shared flashcard runtime. Offline authentication sessions live in an InnoDB table as one indexed row per `(user_id, session_key)` in `wp_ll_tools_offline_sessions`, with hashed secrets, exact column/index/prefix validation, expiry/activity indexes, transactional eight-session eviction, and bounded cleanup. Authentication touch and revocation are fenced by the exact secret hash so a replacement token cannot be accepted or deleted; logout authenticates without extending expiry. Legacy serialized user-meta sessions are imported lazily and their exact raw snapshot is CAS-deleted only after exact row/hash readback succeeds; legacy exact-key revocation also uses bounded CAS retries and preserves concurrent or hash-replaced sessions. A concurrent old-code writer, failed import, or conflict must retain source data and fail closed. The eight-session allowance supports independent devices/browser profiles, not eight progress branches; progress events still merge through the existing sync protocol.
- Learner progress ingestion treats each event ledger row and all of its derived word, prompt-card, and category progress mutations as one transaction. Invalidate the verified schema marker before repair, republish it only after full column/index readback succeeds, and require the current installed plus verified markers before batch, offline-event, or server-event source resolution and mutation; this runtime gate uses cacheable option reads rather than repeating full schema `SHOW` queries. Verify the plugin progress tables and the core `users`/`usermeta` tables are InnoDB before any event or offline state write, serialize mutations with the learner's `users` row, use a unique savepoint when the caller owns a transaction, and clear user-meta caches after the lock and after commit/rollback. Public AJAX admission must keep the complete event collection within its byte, depth, node, and item ceilings before individual events are processed. Offline sync rejects more than 200 submitted events before authentication, rate-limit counter writes, or mutation; it never slices an oversized journal into an apparently successful prefix. Before canonicalization, each raw event payload must also independently fit the hard-clamped exact encoded byte budget (64 KiB by default), depth six, and the node ceiling derived from the supported session-category limit (`max(512, category_limit + 128)`, 1,128 by default and 2,000 hard maximum). Rebuild each payload from the strict first-party schema for `word_exposure`, `word_outcome`, `category_study`, the payload-free `listening_activity` marker, `mode_session_complete`, and server-only `stt_api_call`; bound and canonicalize every retained scalar, list, Practice result, and gender-state field, and silently discard unknown or cross-event keys so stale offline journals are acknowledged instead of retrying forever. Client identity may enter the payload only from the sanitized top-level fields when the explicit identity-storage policy is enabled; a nested `payload.device_id` or `payload.profile_id` must never bypass that policy. Repeat the same exact encoded budget check after normalization, category remapping, and optional identity enrichment; reject the canonical payload if it no longer fits. Use `scripts/audit-progress-event-payloads.php` through WP-CLI for a value-free, identifier-free live schema inventory before changing this contract; every source read in that audit must fail closed rather than converting a database error into a complete empty report. State-only offline sync remains available while event ingestion is paused. The browser must keep every failed event UUID in its scoped journal, honor typed progress-sync `Retry-After` JSON or headers as one bounded cooldown, persist that scoped deadline across same-tab or offline reloads, journal new activity without issuing repeat POSTs or postponing the server-owned deadline, and automatically retry the exact ordered batch when the cooldown expires. A partial success must preserve any newer-activity flush timer; a full successful sync or a real user/wordset context reset clears the cooldown. Never publish a ledger row without its derived state, silently drop a failed UUID, auto-convert WordPress core tables, or turn a retryable engine/schema failure into partial success.
- Dictionary lookup and image-match indexes are complete materializations, not disposable best-effort caches. Schema/engine/index checks and every source post, taxonomy, metadata, browse-filter, page, and final-result query must clear and inspect the database error state. A failed or incomplete source read preserves the last published rows/hash/cursor, does not cache an authoritative empty/partial result, and returns typed retryable state before public cache locks or cold-build admission are consumed. Per-entry row replacement is transactional and must preserve an enclosing caller transaction with a collision-resistant savepoint.
- Signed-in games rank eligible words before launch caps and again when choosing round targets. `ll_tools_wordset_games_priorities()` reads the current learner's course and local-day roster without creating a daily board. `ll_tools_wordset_games_rank_batch()` combines outstanding Starred, Due and In Progress targets with fresh stars and progress. Word Rush also opts into Hard. It reads outstanding goal IDs ahead of its random study window, rechecks eligibility for each page and ranks compatible pictures again when a new call starts. See `scripts/PRIVATE_GAME_DEMOS.md`. Before the overview exists, the planner uses level review intervals and contextual credit on the current batch. Keep the roster private and pass only `game_priority` with authorized words. Priorities never expand eligibility or override a signed level, a Bubble Pop cycle, authored Line Up order or option conflicts. Offline profiles use their local stars and study state. Frog Pond, Dragon Hatchery and Hungry Monsters report scored choices through `openPictureGame`. Introductions and replays earn no credit. Correct retries preserve the earlier miss. Daily vocabulary goals count each matching word once.
- The wordset game overlay exits straight to the catalog through the shared run reset. The browser Back action consumes the game history entry without triggering a second navigation.
- The learner Games catalog and level rotations offer Word Stack as the speaking game. The manager-only ZIPA hosted preview retains a single-word comparison for provider diagnostics. Old Speaking Practice level links return to the wordset.
- Games catalog previews start when scrolled into view. Each clip holds its ending frame for a second, then fades back to the opening and repeats. Each still preview is the exact opening frame of its clip. The still is also the preview shown with reduced motion. The offline exporter bundles both assets from the shared Games catalog mappings.
- A WordPress games page can supply a browser-only speaking catalog through `useBrowserSpeakingCatalog`. For ZIPA, the same access decision enqueues the bridge and renders the pending cards in the initial HTML. Only labels and icons render synchronously. A bounded request fills the existing cards and offers an in-card retry on failure. Device speaking entries use the local recognition bridge and may launch for guests. Other games keep their WordPress catalog, authorization, and progress behavior. Word Stack pacing uses speech onset after the microphone and a visible prompt are ready. Spawn timing retains recording, recognition, and playback time.
- ZIPA is an opt-in wordset speaking provider. `includes/lib/zipa-settings.php` validates the saved wordset profile and per-word overrides. `includes/pages/wordset-zipa-games.php` owns the bounded speaking catalog and manager-only hosted preview. A curated catalog shares one hydration across both games and can contain up to 1,000 cards. A round samples at most 60, while ambiguity checks use the full eligible deck. The browser downloads checkpoint files after consent and reuses verified, hash-addressed cached files in the same browser profile. PHP and browser scoring consume the same declarative matcher configuration, including contextual vowel equivalences and weighted sound pairs for both games. See [ZIPA speaking games](docs/ZIPA_SPEAKING_GAMES.md).
- A ZIPA card can reference a public same-site audio attachment with reviewed IPA. This reference lives in the website's ZIPA catalog. Vocabulary recording selection and offline export use the ordinary word recordings.
- ZIPA scores the complete utterance first. When it finds no match, both runtimes use bounded, space-tolerant IPA spans and apply the wordset's spelling and pronunciation rules to each span. Whole-deck ownership and overlapping spans are resolved before filtering active cards. A per-word Close rule may name one exact phonemic competitor and accept its listed form when that competitor is out of play. Word Stack retains the rendered heard spelling for Close matches and shows the cleared card's spelling beside it when the letters differ. `ZipaGamesTest` and `zipa-matcher.test.mjs` cover span scoring.
- Speaking Practice fits the picture, progress bar and recorder or comparison panel into the game viewport. Its waveform shares the Word Stack recorder styles. Retry resets capture and playback for the current prompt. Next advances progress. An incoming picture keeps the prompt frame visible with a sheen during loading. Capture starts after the current picture or text fallback is available. ZIPA grades otherwise unmatched Practice speech by similarity to the prompted word, with orthographic comparison when available. Wordset vowel and consonant features can grade substitutions outside the explicitly configured Close pairs. An exact answer owned by a different card stays wrong.
- [One Play action](docs/USER_INTERFACE_GUIDE.md#start-games-with-one-action) opens the game dialog before any deferred round fetch. Keep the loading indicator visual and announce progress to assistive technology. Start the first turn as soon as its assets are ready. Only a browser restriction on required sound calls for an extra audio gesture. One pending launch owns the request and any audio context started on the tap. Returning to the catalog aborts the request and prevents its result from starting a run. A failed launch offers Retry and Back to games in the same dialog.
- Listen for gender is a standalone Games-page pilot for Ev Eşyası 1 in Bingöl Merkez. It alternates choosing a sentence with its noun masked, choosing a noun from a masked sentence, and choosing the spoken agreement that fills the masked gap. The Games card opens a full-screen modal in the current document so the launch tap can start sound. Closing the modal restores the Games page position and focus. Direct links attempt autoplay and offer a single Listen control if it is blocked. Each round plays its prompt first, then audio choices in displayed order with written labels. The missing-agreement round plays only the masked sentence as its prompt. Each answer is a radio label with a separate replay control. The learner selects an answer, then sound and icons mark the result, gender colors appear, and the native model plays before the next round opens automatically. The results use the Practice quiz score thresholds and report the number answered correctly on the first choice. The score is scoped to the current run and resets when the learner plays again. `includes/data/wordset-gender-game-pilot.php` binds each derived clip pair in `media/game-gender/` to a reviewed source recording. If a word changes gender, leaves the lesson, loses its source recording, or its source transcription changes, that entry drops from the playable pool. Every playable frame includes both genders. The pilot is independent of quiz progress and daily goals.
- Bubble Pop handles presses directly on the canvas. Keep touch and click fallbacks available even when the browser supports pointer events. One tap must affect only one bubble, including when a picture overlaps a decorative bubble. The tablet tests in `tests/e2e/specs/wordset-games-space-shooter.spec.js` exercise the young child launcher and duplicate events.
- Bubble Pop fits a grid of large picture bubbles to the available viewport. The bubbles travel at a steady speed from their settled positions to the board edges. The top row exits upward and lower rows rise before curving outward so every position clears at the same round deadline. The grid reflows when the viewport changes, keeping the current prompt, elapsed travel and remaining answer time. Choice counts and answer windows are independent of the viewport. Bubble Pop uses four choices. In each run, it awards one bonus life at 60 correct answers and one more every 20 correct answers after that. This counts correct answers independently of coins. A heart travels from the popped bubble to the lives counter, while the game queues a short cue after the pop and before the next prompt. Reduced motion shows the heart at the counter with an opacity change. The browser keeps the full prompt history for the current pass by learner and wordset, including across game launches and reloads. The normal signed-in game fetches bounded batches from its visible in-progress and learned scope, retaining previously shown words as possible picture choices. A new pass begins when the server confirms the current eligible pool is exhausted. Guest, offline, and level launches use the history to prioritize fresh prompts within their own loaded pools. Bubble Pop prefers one suitable distractor from the target's primary category and a pair from one other primary category, with matching parts of speech where possible. An eligible prompt that cannot form a category pair can use other compatible pictures so it still gets a turn. Bubble Pop skips words whose quiz presentation pairs a picture with text, including when the word also appears in a picture-only lesson.
- Unscramble builds answer tiles from the vocabulary target spelling, with a fallback to legacy vocabulary fields. Tiles use the target language's lowercase spelling and retain accents. In Turkish and Zazaki, dotted and dotless i are distinct tiles. Two tiles showing the same letter can exchange positions and still solve the word. The associated recording supplies playback. Tiles wrap on narrow boards. A move shifts the intervening letters and keeps spaces fixed. The renderer animates changed positions by tile ID and honors reduced motion. Drags use the release position and cancel on the source slot, fixed spaces, outside the tiles or an interrupted gesture.
- Word Stack earns a blast every ten spoken Right clears in the current run. A blast clears one active box and replays its isolation recording. It updates the round count without emitting a speaking outcome. Aiming fences microphone capture, and recording resumes after reference playback. Once the banked blasts cover every remaining word, including queued words, the game spends them one at a time and replays each isolation recording before showing the win. Resuming after a pause replays any interrupted clip. A burst result can clear distinct cards that were active when microphone capture ended. The run emits a Right for each cleared card, takes one pace sample per utterance, and waits for the reference clips in spoken order before reopening the microphone. When a clear leaves no visible box, bring an incoming box into view immediately. If no active box remains, draw up to two from the queue after the first complete clear and up to three after later clears, then resume the usual timed spawns. Word Stack reserves three separate columns on narrow canvases for these waves. Word Stack requests a screen wake lock only while an unpaused round is visible. Pause, finish, exit and page hide release it. A stale permission response releases its own lock.
- Word Stack waits for reference playback to end before showing the result. The playback watchdog tracks stalled media progress, and the microphone stays closed after the last clear. A win adds one local confetti burst to the results unless reduced motion is requested.
- Word Stack measures the full board above its fixed controls and transcript area. On-device ZIPA uses a bounded AudioWorklet buffer and one in-flight overlapping window. Only a recent full-credit window may end a voiced attempt before the normal silence deadline. Reference playback, pause, and exit fence capture and late results. Word Stack plays each known reference even after a failed preload. Resume replays unfinished references before reopening the microphone. Unsupported worklets and hosted scoring use the existing recorder. `zipa-window-capture.test.mjs` and the Word Stack Playwright fixture cover these paths.
- Deferred vocab-lesson taxonomy preparation advances only from complete parent/child term reads; a taxonomy error preserves the current materializer generation and cursor. A normal lesson's targeted category count must also be complete: failure returns a typed retryable HTTP 503 before the legacy full-category fallback can run. Sparse wordset-page fallbacks must not recover deferred progress counts by hydrating every prompt card, and catalog/game/media requests must retain their abort-generation fence plus a bounded request deadline so page navigation or a stalled response cannot publish stale state or leave a permanent loader.
- User-facing asynchronous mutations and bounded loaders must settle visibly on timeout: abort when the transport supports it, ignore late responses with the same generation/session token used for navigation, restore controls and `aria-busy`, and expose translated retry/error state. Every shared vocab-lesson category-settings writer must use the same named target-category lock, require transactional InnoDB term metadata, perform its verified settings writes plus one revision advance in the same transaction, and evict any term-meta snapshot that may predate the lock. This includes lesson autosave, taxonomy add/edit forms, direct Line-Up/default/audio/image writers, duplicate/copy paths, and import; category deletion takes the same lock before settings can disappear. Imported values must pass the canonical per-key shape and bounds, the private revision key is never imported, omitted Line-Up fields preserve local state, and a failed newly-created category rollback is successful only after the term and metadata are verified absent. Durable jobs validate the complete category-meta payload before starting category batches; each category-detail chunk and multi-category Line-Up remap also validates every planned item before its first write, and every positive Line-Up source word ID must have a positive imported-word mapping. Assign-existing imports resolve categories by the exact wordset-owned slug and add only newly inserted term IDs to undo, while duplicate `new` mode never reuses a same-name owned category. An older client revision is rejected after a newer target edit has committed, and the browser retains only the latest queued form state. That target revision does not represent a source category's later Line-Up order/direction change when an isolated target still uses source fallback; dependency revisions, materialization, or ending inheritance is a deliberate structural follow-up tracked in `MAINTENANCE_BACKLOG.md`. Category-title saves restore the editor for explicit retry after timeout. Timeouts must not cause a second ambiguous write, silently advance a queue, or replace a complete last-known-good payload with an empty result.
- Category creation for import, duplicate, and editor split flows must use `ll_tools_create_new_wordset_category()`. Its WordPress 6.1+ scoped creation token is carried through the earliest pre-cleanup duplicate-confidence filter and `create_term`; the exact term/taxonomy mapping is captured before ordinary filters run, both capture paths must agree when both run, and a final-priority protector suppresses core's unchecked cleanup after any capture conflict. Only that proven raw mapping may receive owner/settings writes or be rolled back, and a concurrent duplicate-confidence winner is never adopted, mutated, counted as created, or added to Undo. Template imports force isolated ownership even when the global isolation option is disabled. A created object whose cleanup cannot be verified remains explicitly tracked for Undo with a critical failure marker but does not increment successful-create statistics; rollback removes and proves relationships absent before deleting their discoverable taxonomy mapping, and Undo must repair a proven half-mapping or zero-taxonomy orphan and verify all exact rows absent before counting deletion. Regular imported term-meta replacements must prove deletion, check every add, compare ordered raw serialized readback, and propagate typed failures through both template and ordinary wordset imports.
- Multi-category import writes acquire every target-category lock in sorted ID order and hold one outer transaction across the complete validated chunk; an inner category writer may reuse only the same live database connection through its reference-counted lock depth and savepoint, and reconnect invalidates that ownership. Category-generated page work remains deferred until the outer commit. A thrown exception or returned `WP_Error` preserves the affected queue entry, clears its stage-specific synced marker, and schedules both bounded reconciliation passes; rollback restores the exact preexisting deferred queue rather than publishing maintenance for reverted settings.
- Import Undo treats post deletion as a verified database mutation: it snapshots and locks the exact post, metadata, revisions, relationships, comments, and comment metadata; repairs only proven residual rows; verifies taxonomy counts; and counts success only after commit. Attachment Undo requires a helper-owned top-level transaction. Every candidate file path is durably journaled and its one-shot worker is scheduled in the same transaction as attachment-row deletion, while physical unlinking happens only after commit; failure retains the journal for the bounded worker, and rollback evicts staged journal/cron option caches. Newly imported attachments enter Undo immediately after creation and before any thumbnail hook can run.
- Content-lesson completion autosave keeps one active request generation. A transport deadline aborts when possible, restores an explicit Retry state without changing the last confirmed completion value, and fences a late response from the timed-out request; do not automatically duplicate an ambiguous completion mutation.
- Text-document review-note autosave is a one-in-flight/latest-queued protocol. The browser submits its last saved note as the same-key compare-and-set base, fences timed-out and late callbacks, and surfaces a conflict instead of automatically overwriting it. The server updates the shared note map with bounded exact-previous-value retries so simultaneous different-key edits are preserved, verifies persistence by readback, and returns HTTP 409 for a stale same-key base; never restore an unchecked whole-array read/modify/write or report success after a failed meta write.
- Audio Processor saves require a server receipt confirming the exact recording and request ID. The admin retains unconfirmed review rows. The wordset editor advances after queuing a clip and keeps its upload in a bounded, serialized background queue until confirmed. Failed saves retain their edits and show a persistent retry action. An ambiguous response preserves the exact upload and request ID. Save and delete share a per-recording lease. The save checks the source revision before writing and verifies the resulting file, post, and processing metadata before reporting success.
- Audio Processor processing and deletion share one UI mutex so destructive actions cannot overlap processing or another delete flow. Bulk deletion keeps bounded concurrency, per-request deadlines, `aria-busy`, and retry selection only for failed recordings; per-recording processing deadlines likewise release the UI without accepting a late result. The delete endpoint is idempotent through the four-phase receipt contract (`pending`, `post_deleted`, `cleanup_failed`, `deleted`) and an exact-owner per-recording lease, captures safe file paths before mutation, requires `wp_delete_post()` to succeed before unlinking files, and completes authoritative parent cleanup before terminal publication. A veto or database failure must leave the live post and files usable.
- Offline bundle preparation must reject a compressed input larger than 2 GiB before constructing `AdmZip` or replacing the prepared workspace; code-level overrides remain hard-capped at 4 GiB. Keep the existing entry-count, per-entry, total-uncompressed, traversal, and symlink validation before extraction.
- Deferred normal vocab lessons use a category-targeted cached count, render up to six bounded content-aware shell cards, and add lightweight image-sized shimmer cards up to a 60-card initial DOM ceiling. The cold count keeps specific wrong-answer candidate discovery scoped to the lesson category. If the exact expected category count is larger, one `+N` remainder card communicates the rest without creating unbounded nodes or hydrating additional words, recordings, or media. Large standard learner grids must continue through the serial order-materialization and signed page-cursor path; do not restore one full HTML response or an unbounded all-word/media probe. The text-answer media decision compares targeted all-word and image-backed aggregates so every page uses one category-wide presentation. Prompt-card lessons keep their separate bounded three-card shell.
- Learner Line-Up availability and launch requests inspect only a capped saved-order prefix and bounded title-ordered fallback, clamp every filterable minimum/launch/scan value to the public hard ceilings, and hydrate at most 60 selected published word IDs. Database failures in category discovery or either bounded candidate query return typed retryable state instead of becoming an empty/not-configured category. Complete sequence expansion remains an explicit admin editing flow; do not reuse it in the learner catalog or launch path. The authoring order is still stored in `ll_category_lineup_word_order` termmeta, so WordPress may deserialize a complete legacy value when any key primes that category's metadata cache; this means iteration and candidate hydration are bounded, but physical legacy metadata hydration is not yet. A future storage migration must move the complete authoring order outside the shared termmeta object cache, retain a bounded runtime projection plus exact count/version, update every writer and export/import/isolation fallback, and remove legacy rows in bounded maintenance batches rather than pretending a local prefix parser removes the peak.
- Staff inactive-category preview preparation advances word-image conversion in bounded ID-keyset batches (10 by default, 25 hard maximum per continuation) behind an exact-owner renewable lease. The cursor advances only after complete success or an idempotently terminal disappearance; retryable failures stay on the same image. JavaScript continues one serial batch while exposing polite progress; no-JavaScript requests persist the cursor and can be resumed. Do not restore the former all-image query/mutation loop. The published lesson-category map remains a complete semantic map: cold rebuilds are single-owner, a complete seven-day last-known-good payload returns immediately under contention, and a truly cold contended build fails closed instead of starting a duplicate scan. The winning cold builder still enumerates all published lessons; replace that proportional pass with durable materialization only if production measurements justify the added state machinery.
- The offline export admin page lazy-loads category options for the selected wordset through its guarded AJAX endpoint. The admin and wordset manager pages share `js/wordset-offline-export.js`. Both start and step requests have deadlines through body parsing. Resume resends an unacknowledged start with its original form values and request ID. The server scopes its job token to the user and settings and serializes start retries with export steps. After the first acknowledgement, Resume uses the existing token and checkpoint. An expired or unusable checkpoint enables a fresh export.
- Offline STT accepts at most 15 seconds of 16 kHz mono inference audio. Keep browser blob/duration checks and the Android PCM byte, Java sample, and JNI sample ceilings aligned; the native boundary remains authoritative.
- Offline shell copy inventory and dependency ordering live in `ll_tools_offline_app_runtime_assets()`; synchronous and resumable exports share the checked shell writer. Package `offline-app/speaking-score.js` before `offline-app/offline-app.js`, and treat data, HTML, manifest and README write failures as export failures. Speaking Practice must stop a late microphone stream if its launch was closed while permission was pending.
- Frontend teacher-class `admin-post.php` actions must account for limited-role redirect handling so teachers are not bounced to the site home after valid class actions.
- Teacher-class admin rendering must page classes, account options, and learner progress before hydration. Membership is still stored as serialized bidirectional ID arrays; replacing that contract requires a staged data migration, not an interactive full-class scan.
- A non-empty Practice session records the exact result shown to the learner in its existing idempotent `mode_session_complete` event under `payload.result = {schema:1, kind:"practice_first_try", score_given, score_maximum, score_basis:"first_try_distinct_words"}`. The server must reconstruct the canonical shape, require integer `0 <= score_given <= score_maximum` within the configured bound, discard result data for other modes, and compute percentages for reports instead of accepting a submitted percentage. Teacher-class reports may read only the already-paged current learners in the class's fixed wordset. Practice-result reads use a configured two-learner batch (five hard maximum) that automatically shrinks when the scan depth would exceed the approximately 24 MiB aggregate-query budget; the default fetch is 500 retained rows plus one truncation sentinel per learner, and SQL excludes payloads above 16 KiB before PHP hydration. A query failure must propagate as `query_failed` and render translated `Unavailable` cells with empty sort values rather than false zero/no-data results. Do not restore one ledger query per learner or increase the batch/scan budget without a peak-memory measurement. These are client-reported formative Practice results governed by detailed-event retention, not tamper-resistant grades or permanent class attribution. LMS passback must add server-verifiable assignments/attempts plus a durable after-commit delivery outbox; never perform outbound delivery inside the learner-progress transaction.
- Official assignment grades must come only from a published immutable revision and server-computed first answers. Start, answer, and finalize paths lock their exact learner/attempt scope, enforce attempt/window bounds, make retries idempotent, and commit the selected grade plus any deduplicated delivery rows atomically. Schedule external work only after the owning transaction commits; a nested savepoint finalization returns an explicit deferred-scheduling signal to its outer owner.
- The grade-delivery worker claims at most twenty due rows with an exact-owner expiring lease, serializes one destination/learner, re-reads the current selected grade before every send, supersedes stale revisions, bounds retries with jitter/`Retry-After`, and persists no response body, token, URL, raw provider ID, email, or unredacted diagnostic. Installer repair and a throttled marker-only runtime resumer re-arm stranded durable rows; a due-query error schedules a bounded retry instead of masquerading as an empty outbox. Privacy erasure must return an explicit retryable error while a claimed delivery is processing and must not delete its audit or mappings beneath an external call.
- Plugin activation must reschedule the earliest durable pending/retry delivery because deactivation clears only the worker event, not its rows. WordPress account deletion removes local delivery mappings before assignment grades/attempts and Google credentials without calling a provider. One atomic per-user/per-site option acts as the deletion tombstone and is installed at priority 1, before ordinary `delete_user`, `wpmu_delete_user`, or `remove_user_from_blog` cleanup. The bounded worker then drains the shared per-user advisory lock, transactionally erases and verifies local sessions/progress/study meta/class membership, and repeats that verification after core's post-delete boundary; a writer admitted before the tombstone is therefore removed even if it commits after the first cleanup attempt. Lock/schema/verification failure keeps the tombstone and schedules another pass, and post-delete cleanup may omit only the already-vanished user-row lock after the advisory barrier succeeds. Network deletion prepares every affected site before WordPress removes membership; ordinary multisite removal completes against durable absent-membership proof. Assignment, mapping, and credential writes recheck that tombstone under the user-row transaction fence, and a stale cron consumer must never recreate a completed tombstone. Recovery keyset-pages at most fifty tombstones per pass and a throttled init resumer covers failed cron writes. Manual privacy erasure holds an exact-owner per-call lease inside one stable bounded job fence, transfers ownership only by compare-and-swap between successful continuation pages, releases only its own lease on an explicit error, and lets an abandoned job expire. Privacy exporter/eraser storage failures return `WP_Error`; `done=false` is reserved for successful bounded continuation so WordPress does not silently omit data or immediately loop forever.
- Local study-data erasure must fail before mutation unless `users`, `usermeta`, `posts`, `postmeta`, offline-session, progress-word, and progress-event tables are all verified InnoDB. It establishes the per-user offline-session advisory lock before the user-row transaction, revokes current and legacy bearer sessions, removes both sides of teacher-class membership, deletes progress rows and erased user meta, verifies every surface, and rolls the complete local change back on any read, write, verification, or commit failure. Usermeta existence, deletion, and readback decisions must use error-detecting current reads; a failed read, delete, or absence verification rolls back erasure instead of treating uncertainty as absence. Serialized class-roster SQL is only a bounded candidate filter; exact deserialized values certify reverse membership so numeric array indexes cannot block erasure. Offline session creation/import and full sync, browser/direct progress batches, server-recorded STT events, ordinary class-membership mutations, browser study-state/goals/recommendation/queue writes, content completion, inactive-category hide, and progress reset use the same advisory lock and recheck the privacy fence after acquisition, so a writer either finishes before erasure and is removed or fails closed until the fence is released. Keep every read that feeds a grouped write inside that outer boundary. Automatic getter/migration repairs use exact non-inserting SQL compare-and-swap with cache eviction, and applied legacy completion replay takes a fresh per-user source snapshot under the lock; do not nest the non-reentrant advisory lock inside their low-level helpers.
- Google Classroom OAuth uses exact redirect URI state, one-use PKCE, fixed HTTPS Google origins, bounded responses, encrypted refresh credentials, least-privilege connection scopes, and teacher/class capability checks. Under the teacher user-row lock, server admission caps each teacher at twenty stored connections and five nonexpired OAuth generations; the admin UI must use those same hard limits rather than being the authority. Expired OAuth-state envelopes are removed by an hourly 100-row bounded cleanup and exports expose only safe state metadata. The connection screen and course list are not grade-passback compatibility: all Google writes remain fail closed even when the deployment constant is set until a registered provider adapter and provider-owned CourseWork/submission mapping consume only a finalized authoritative grade and pass sandbox tests. See `docs/GOOGLE_CLASSROOM_SETUP.md`.
- Moodle setup and acceptance are documented in `docs/MOODLE_SETUP.md`. The protocol and AGS transport live in `includes/lms/lti.php`. Protected tool keys, immutable issuer/client/deployment registrations, exact HTTPS endpoint origins and browser-bound one-use launch state establish platform trust.
- `includes/lms/lti-accounts.php` binds the signed course and resource link to a Wordboat class and lesson. Guided setup requires both the Moodle instructor role and a locally authenticated class manager, using an encrypted short-lived ticket bound to that WordPress user and session. A learner launch without a custom activity ID resolves only an exact guided mapping. Explicitly parameterized legacy mappings retain first-launch pinning. Account identity is issuer plus subject. Existing Wordboat learners explicitly authorize their first connection. Moodle roles never grant WordPress staff privileges.
- `includes/lms/assignment-experience.php` projects exact word exposure/outcome events in the answer transaction for schema-2 vocabulary snapshots, preserving schema-1 behavior. Only fixed server-scored assignments enter the durable AGS outbox. Check a real Moodle launch, persisted progress and its gradebook before opening student enrollment.

- Client-originated progress events must supply their stable UUID; do not invent one during sanitization or retry-failure accounting because a retry would bypass ledger deduplication. Server-originated events may still generate a UUID when the unique server action is created.
- Audio Processor deletion receipts have `pending`, `post_deleted`, `cleanup_failed`, and `deleted` phases. They retain only uploads-root-validated cleanup paths, parent-cleanup state, and an exact receipt token. Prearm the cleanup retry before deleting the post, then authoritatively verify post absence and parent cleanup before terminal publication. Retry tokens and attempt generations are monotonic: a stale attempt cannot rearm or overwrite newer state, while lock contention reschedules without consuming an attempt. Bounded exponential single-event retries verify file and parent cleanup; exhausted automatic retries enter an explicit non-autoloaded retained-failure state so an authorized manual retry or maintenance review can finish cleanup without losing the orphan path. Only a stale pre-delete journal for a still-live post expires automatically.
- IPA Keyboard lesson links are a requested-category lookup, separate from the complete public lesson-category map. Pass only the current bounded category IDs and retain the 100-default/250-hard ceiling rather than scanning every published vocabulary lesson.
- Deleted-account cleanup has a read-only completion path for already-empty local data. It must prove current-site/account removal with error-detecting reads, retain the durable tombstone, drain the same per-user advisory lock, and verify every local session/progress/study-meta/class surface before skipping local erasure. Normal LMS/Google cleanup still completes before fences are removed. Manual erasure and any remaining local deletion retain the InnoDB/rollback prerequisites. Storage-engine blockers persist a reason, bounded table details, and a retry time with 15-minute-to-six-hour backoff; both direct workers and runtime/activation resumers honor that due time. The first post-delete boundary can reset a pre-delete deferral for fresh verification. Administrator-only WordPress Site Health samples at most fifty jobs plus one overflow sentinel and exposes no deleted-account identities; queue read errors cannot appear as successful empty cleanup.
- Every teacher-class membership add/remove takes the user lock before the class-row lock and rechecks the exact-owner class-deletion lease after both. Initial and verification reads of both membership arrays must use fresh metadata and detect query failure; a failed read cannot become an empty roster, and rollback must evict any poisoned metadata cache before retry. Deletion publishes that lease before its roster barrier, drains reverse membership only as the exact owner, and re-reads the roster under the class row lock before the transactional delete.
- `user-progress.php` loads `user-progress-schema.php` and `user-study-recommendations.php` at their former definition boundaries. Schema hooks keep their registration order; the recommendation module owns queue normalization, deferrals and planning, while shared user-meta compare-and-swap, AJAX entry points, analytics and selection-launch planning remain in the coordinator. Preserve public callable names when moving either boundary.
- Progress-report word aggregates use direct SQL in 100-learner chunks and may fall back to bounded raw-row evaluation only when the streak-relief filter changes the canonical calculation. The fallback is keyset-paged independently per learner (1,000 rows maximum per page), uses a 10,000-row default and 20,000-row hard scan cap, resolves current audio requirements, and returns no partial summary on a cap, query, or lookup failure. User, word, event, ID, and count query failures remain typed; teacher summaries exclude failed rows and display `Unavailable` rather than turning incomplete reads into zero.
- Direct grade-delivery identity and recipient constructors require the verified assignment-schema marker, open or join the assignment transaction, take the learner row lock, perform a current locking read of both privacy fences, and re-read authoritative mappings before writing. Nested failure rolls back only its savepoint.
- The external `simplefavorites` key remains owned by its source plugin. LL Tools erasure preserves it but uses error-detecting reads to write and verify an LL-owned legacy-completion-erased marker; any read/write/readback uncertainty fails and rolls back erasure. Later legacy completion snapshots must ignore Favorites-derived completion while retaining canonical LL Tools activity and separately owned sources.

# UI color standards (canonical)

Use [the UI guide](docs/USER_INTERFACE_GUIDE.md) for visual hierarchy, shared components, learner copy, and acceptance checks.

Use one shared status palette across user-facing plugin UI so progress states always mean the same thing.

## Canonical status colors
- Learned / success green (dark): `#15803d`
- In-progress / primary blue (dark): `#1d4d99`
- New / neutral gray (dark): `#64748b`

## Supporting light tint colors
- Learned tint: `#d7f8dd`
- In-progress tint: `#d8e8ff`
- Neutral tint: `#eceff3`

## Secondary action colors
- Caution / close / partial: `#D39A00`
- Wrong / hard / danger: `#C64545`

## Source of truth tokens
- `css/wordset-pages.css` in `.ll-wordset-page`:
  - `--ll-wp-pill-green-text` (`#15803d`)
  - `--ll-wp-pill-blue-text` (`#1d4d99`)
  - `--ll-wp-pill-slate-text` (`#64748b`)
  - Light tints: `--ll-wp-pill-green`, `--ll-wp-pill-blue`, `--ll-wp-pill-slate`

## Required usage rules moving forward
- Do not introduce near-duplicate "standard" shades for learned/in-progress/new states.
- Prefer the canonical tokens above; if CSS variables are not available in that scope, use the exact canonical hex values.
- Status mappings must stay consistent:
  - Learned/success/check/right/know -> green `#15803d`
  - In-progress/primary/focus/audio visualizer -> blue `#1d4d99`
  - New/neutral/inactive state chips -> dark gray `#64748b`
  - Close/partial -> yellow `#D39A00`
  - Wrong/hard/danger -> red `#C64545`
- `ll_flashcards_get_mode_ui_config()` supplies the five quiz mode symbols from `media/*-symbol.svg` to the wordset, lesson, quiz and generated offline interfaces. Practice uses progress blue, Learn uses a black cap with a gold tassel, Listen uses gold, Self Check uses green and red, and Gender uses the Progress gender colors. The artwork is decorative. Preserve site-supplied mode icons and the accessible name of the enclosing control.

## Review checklist for UI color changes
- Confirm no old conflicting shades were reintroduced.
- Confirm new user-facing status colors map to the canonical palette above.
- Confirm related surfaces (wordset page, flashcard modes, self-check) stay aligned.

# Static-cache cleanup and lesson mutation recovery

- `includes/lib/static-cache-maintenance.php` admits dictionary/public legacy-file
  cleanup through the shared schema-maintenance whitelist and exact-owner lease.
  Anonymous initialization only checks markers and coalesces a cron event; it
  never enumerates cache files or calls an edge provider. Failed/interrupted
  maintenance attempts retain a five-minute durable cooldown. An unavailable
  directory enumeration cannot acknowledge a migration. Reads/publication stay
  disabled until the security schema is current.
- Public-cache quarantine tracks all active purge owners under its stable file
  lock, separately from retained failure ownership. Completion removes only its
  own token; a full successful purge may clear only the failure observed when
  it began. Later failures and other active workers remain quarantined. Owners
  abandoned for ten minutes become a retained failure recovered by the scheduled
  full purge. `PublicStaticCacheTest` covers overlapping completion/failure,
  old owners, recovery, anonymous admission, and enumeration/backoff failures.
- A completed copy in a paged vocab lesson restarts the bounded order loader
  with replacement semantics, retains the copied card while its new page is
  prepared, preserves its focus, and deduplicates its eventual canonical page.
  Generation checks fence aborted or late prior responses and timers. A typed
  invalid cursor receives one automatic restart; an unrelated transport failure
  keeps its cursor for explicit Retry. A repeated invalid cursor instead exposes
  Retry that starts a fresh replacement generation. Canonical browser coverage lives in
  `vocab-lesson-deferred-grid.spec.js` plus `word-copy-popup.spec.js`.

# Common tasks (file pointers)
- Register/adjust CPTs or taxonomies: `includes/post-types/*.php`, `includes/taxonomies/*.php`.
- Update quiz mode logic: `js/flashcard-widget/modes/*.js`, `js/flashcard-widget/selection.js`.
- Modify quiz UI: `templates/flashcard-widget-template.php`, `css/flashcard/*.css`.
- Adjust auto quiz pages: `includes/pages/quiz-pages.php`, `templates/quiz-page-template.php`.
- Edit embed behavior: `includes/pages/embed-page.php`.
- Tune audio/image matching: `includes/lib/ll-matching.php`, `includes/lib/image-match-index.php`, `includes/admin/audio-image-matcher.php`, `includes/admin/uploads/audio-upload-form.php`.
- Adjust recording interface: `includes/shortcodes/audio-recording-shortcode.php`, `js/audio-recorder.js`, `css/recording-interface.css`.
- Change audio processing: `includes/admin/audio-processor-admin.php`, `js/audio-processor.js`, `css/audio-processor.css`.
- Modify user study state/recommendations: `includes/user-study.php`, `includes/user-progress.php`, `js/wordset-pages.js`.
- Update settings/options: `includes/admin/settings.php`.

# Search hints (ripgrep)
- `register_post_type( 'words'` / `register_post_type( 'word_audio'`.
- `register_taxonomy('word-category'` / `register_taxonomy('wordset'` / `register_taxonomy('recording_type'`.
- `_ll_tools_word_category_id` for auto quiz pages.
- `ll_tools_get_category_quiz_config` and `ll_can_category_generate_quiz` for quiz eligibility.
- `ll_tools_get_active_wordset_id` for default wordset logic.
- `ll_get_words_by_category` for quiz data payloads.
- `llToolsFlashcardsData` for front-end localization data.
- `audio_recording_interface` for recording UI.
- `ll_user_study_` for study preferences.
- `ll_tools_get_masked_image_url` for signed image proxy.
