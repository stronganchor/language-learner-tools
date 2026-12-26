# Language Learner Tools Test Framework

For AI-oriented operational guidance (how to run, add, and modify tests safely), see `tests/AI_TESTING_PLAYBOOK.md`.

This directory contains the plugin test framework:

- `composer.json`: isolated PHPUnit dependency config (separate from plugin `vendor/`).
- `phpunit.xml.dist`: default single-site PHPUnit config.
- `phpunit.multisite.xml.dist`: explicit multisite PHPUnit config.
- `bootstrap.php`: boots the WordPress test suite and loads the plugin.
- `Integration/*Test.php`: PHPUnit integration tests.
- `bin/setup-local-env.sh`: detects Local site DB settings and prints LF-only export commands that are safe to `eval` from Bash even when the resolver runs under Windows PHP.
  - Prefers the active Local runtime MySQL port (when detectable from `AppData/Roaming/Local/run/*`) to avoid stale `local-site.json` ports. When sandbox policy hides that directory, it next uses a literal loopback `DB_HOST` from this site's `wp-config.php`; dynamic or remote hosts are deliberately ignored.
  - Keeps the detected Local DB host/user/password, but defaults `WP_TEST_DB_NAME` to an isolated test schema instead of the live site schema.
  - Uses `bin/php-local.sh` plus `bin/resolve-local-runtime.php`, so Git Bash and WSL do not need a separate Python installation or hardcoded `/mnt/c` paths.
- `bin/install-wp-tests.sh`: installs WordPress core + wordpress-tests-lib and writes `wp-tests-config.php`.
  - Refuses to target the live Local site database unless `ALLOW_LIVE_SITE_TEST_DB=1` is set explicitly.
  - Direct invocation reuses the PHP Local resolver used by `setup-local-env.sh`; present but unreadable Local metadata fails closed before installation or database work. It does not require a separate Python runtime.
- `bin/php-local.sh`: PHP wrapper that supports Linux PHP or Windows `php.exe` with required extensions. Under WSL it prefers a PATH `php.exe` only when it meets PHPUnit 12's PHP floor and normally loads `mysqli`, so PHPUnit child-process tests can bootstrap; otherwise it falls back to the installed Local runtimes.
- `bin/windows-php-runtime.sh`: shared path conversion and subprocess-command helpers for `php-local.sh`, `run-tests.sh`, and `install-wp-tests.sh`. Keep Git Bash/WSL conversion and Windows extension arguments here; mocked shell cases in `maintenance-doc-contracts.spec.js` cover converter priority, fallback, and paths containing spaces.
- `bin/wordpress-test-core.sh`: shared bounded bootstrap-file check for the installer and PHPUnit runner. A core cache must include single-site and multisite bootstrap dependencies; two query-class files alone do not establish a complete installation. `test-runner-contracts.spec.js` exercises incomplete caches without booting WordPress.
- `bin/run-tests.sh`: installs test deps (if needed), repairs missing WordPress test libraries when possible, and runs PHPUnit.
  - PHPUnit 12 receives all selected files in one invocation, with its options intact. Do not restore the old per-file splitter: its incomplete option parser treated newer option values as test paths and could overwrite coverage/JUnit reports between files.
  - When this repo is inside a Local site and `local-site.json` is available, it now auto-applies `bin/setup-local-env.sh` before bootstrap so stale `.env` DB ports do not keep pointing at an old Local runtime.
  - On PHPUnit 12+, it also patches the local `wordpress-tests-lib` bootstrap to replace WordPress' removed legacy annotation-parser calls.
  - It also runs PHPUnit with a temporary cache directory outside the repo and cleans stale `tests/.phpunit.cache` leftovers so test runs do not dirty the plugin worktree.
- `bin/bootstrap-and-test.sh`: end-to-end helper (`setup -> install -> test`).
- `bin/setup-local-http-env.sh`: matches the current Local HTTP runtime for this site path, reads its canonical domain from `local-site.json`, and exports Playwright URL vars through the same cross-platform PHP resolver.
- `bin/ensure-local-site.cjs` and `bin/local-test-runtime.sh`: prepare the matching Local site before database/browser tests. On Windows they can open Local and start a stopped site through Local's authenticated loopback API, then wait for readiness. They never restart an already-running site or stop Local after testing.
- `bin/run-e2e.sh`: preserves a configured canonical `LL_E2E_BASE_URL` from the caller or local env files, falls back to matching Local runtime detection only when no URL is configured, then installs Playwright deps/browsers only when the bundled Chromium executable is actually absent and runs browser E2E tests.
  - Before an executing run (but not `--list`/help), `bin/wordpress-readiness.sh` warms the credential-free canonical `/wp-admin/` URL within one 180-second total deadline so cold Local startup does not consume the first test's navigation budget. A PHP-CGI recycle may briefly return 502/503/504 or close/refuse its connection; only those readiness failures receive up to three attempts with one-second delays, each using the remaining deadline. Authentication/configuration errors and timeouts fail immediately; browser tests keep their normal budgets. Set `LL_TOOLS_E2E_SKIP_READINESS=1` only for a runner that has an equivalent readiness gate; `LL_TOOLS_E2E_READINESS_TIMEOUT_SECONDS` may override the bound from 1 to 600 seconds.
  - A network-restricted sandbox skips the browser installer when its policy also hides the global Playwright cache; tests then fail fast at launch if Chromium is genuinely absent. `LL_TOOLS_E2E_SKIP_BROWSER_INSTALL=1` provides the same explicit offline behavior.
  - Under Git Bash, the wrapper runs npm's JavaScript entry point and Playwright's installed CLI through the resolved Node executable. This avoids PATHEXT selecting npm's extensionless shell shim or handing its shebang to WSL.
- `bin/run-performance-benchmark.sh`: reuses or refreshes the static `ll-perf-*` Local-site fixture, completes and verifies the target wordset's bounded durable category-search materialization outside timed scenarios, and runs the opt-in performance benchmark.
- `performance/profile-recorder-summary-fresh-process.ps1`: local-only, checksum/tag-guarded first-cold, later-cold, and warm six-category profiles in separate PHP processes. Separates bootstrap/authentication setup from the exact production batch builder; SQL attribution is not PHP phase timing. See `performance/README.md` for matching reset/baseline rules and the static safety contract.
- `e2e/*`: Playwright configuration + browser test specs.

## 1) Prerequisites

- PHP CLI 8.3+.
- Composer.
- WordPress PHPUnit test library (`wordpress-tests-lib`) and a test database.

These are PHPUnit prerequisites; the installed plugin supports PHP 8.0+ as
declared in `language-learner-tools.php`. Filesystem-only Playwright contracts
need Node and the installed `tests/e2e` dependencies, but no WordPress database
or running Local site. See the review checks below before starting services.

## 2) Install PHP test dependencies

Run from plugin root:

```bash
cd tests
composer install
```

This installs PHPUnit to `tests/vendor/`.

## 3) Point tests to WordPress test library

Set `WP_TESTS_DIR` to your wordpress-tests-lib path:

```bash
export WP_TESTS_DIR=/tmp/wordpress-tests-lib
```

On Windows PowerShell:

```powershell
$env:WP_TESTS_DIR = "C:\tmp\wordpress-tests-lib"
```

`$WP_TESTS_DIR` must contain `includes/functions.php`.

### If you don't have wordpress-tests-lib yet

One quick way:

```bash
mkdir -p /tmp/wordpress-tests-lib
svn co --quiet https://develop.svn.wordpress.org/trunk/tests/phpunit/includes/ /tmp/wordpress-tests-lib/includes
svn co --quiet https://develop.svn.wordpress.org/trunk/tests/phpunit/data/ /tmp/wordpress-tests-lib/data
```

For this existing repository, prefer `tests/bin/install-wp-tests.sh` or the
repair behavior in `tests/bin/run-tests.sh`. The test framework is already
customized; `wp scaffold plugin-tests --force` would overwrite maintained
configuration and is not a setup step for this checkout.

## 4) Run tests

Category video source selection is covered by `Integration/CategoryVideoDataTest.php`.
`e2e/specs/category-video-export.spec.js` exercises the real browser video/audio
encoder without WordPress; `e2e/specs/category-video-admin.spec.js` uses the local
authenticated admin shell with controlled source responses. See
`../docs/CATEGORY_VIDEO.md` for the renderer and source contract.

Static-cache maintenance and overlap guards are in
`Integration/PublicStaticCacheTest.php`. Password and vocabulary privacy guards
are in `Integration/VocabLessonPasswordAccessTest.php` and
`Integration/VocabShortcodePrivacyTest.php`; paging admission/checkpoints are in
`Integration/VocabLessonDeferredGridTest.php`. Use the normal PHPUnit wrapper
for these WordPress-dependent guards. Client recovery fixtures are
`e2e/specs/audio-recorder-category-switch.spec.js`,
`e2e/specs/vocab-lesson-deferred-grid.spec.js`,
`e2e/specs/wordset-study-save-recovery.spec.js`, and
`e2e/specs/word-copy-popup.spec.js`; they use isolated markup and mocked transport
and can run directly through the installed Playwright CLI.

For public HTML cleanup and cold-work admission, run
`Integration/PublicStaticCacheLifecycleTest.php`, `Integration/PublicStaticCacheTest.php`
and `Integration/DictionaryFeatureTest.php`. The Category Video data and AJAX
contracts live in `Integration/CategoryVideoDataTest.php`. The recorder revision
and preparation contracts live in `Integration/RecorderMutationProtocolTest.php`.
The isolated browser renderer and recorder regressions can run directly with the
installed Playwright CLI. The Category Video admin browser fixture needs Local.

The Category Video controller regression `category-video-controller.spec.js`
uses isolated transport and renderer doubles to cover retained completed
downloads, original selection/settings labels, localized failures and incremental
1,000-row pagination without recreating earlier DOM nodes. The real renderer
spec separately covers playable output, predecode admission and serialized
native decoding across cancellation/replacement; it is not a universal codec
allocation or physical-device memory guarantee.

Recorder creation receipts and text revisions are covered by
`Integration/RecorderMutationProtocolTest.php`: completed-response replay,
immutable request binding, pending/expired refusal, receipt storage faults,
cross-tab conflicts, read-only recovery, failed source reads and a competing
database connection. Run with `RecordingWorkflowTest.php` and
`SecurityHardeningRegressionTest.php`; the mocked browser counterpart is
`audio-recorder-new-word-submit.spec.js`, including later recording types and
stale recovery responses. Browser mocks and PHP handler tests cover separate
layers; neither substitutes for physical microphone/device acceptance.

`Integration/AutomationTranslationLessonLookupTest.php` owns exact slug lookup,
legacy filtered-title compatibility, shared request budgets and no-write source
failures. Run it with `AutomationRestApiTest.php` after changing translation
selectors or batch limits.

`Integration/PublicStaticCacheLifecycleTest.php` covers bounded disk cleanup,
legacy adoption, protected fallback, publication/lease overlap, inventory faults
and filesystem containment. Run it with `PublicStaticCacheTest.php` so layout
changes also exercise existing HIT/STALE, purge and quarantine behavior.

### Documentation and source review without WordPress

From the plugin root, with local dependencies already installed:

```bash
php scripts/build-ai-context-pack.php --all --manifest-only --check
php scripts/check-i18n-source-pot.php
cd tests/e2e
node node_modules/@playwright/test/cli.js test specs/maintenance-doc-contracts.spec.js --reporter=line
```

The maintenance spec checks shortcode/bootstrap/REST documentation, context
packs, source guards and local CLI fixtures without using a browser/page
fixture. The direct installed CLI works without Local; `run-e2e.sh` also skips
startup and HTTP readiness when only this spec, `local-site-startup.spec.js`,
`test-runner-contracts.spec.js`, `release-package-contracts.spec.js`,
`fixture-file-ownership.spec.js`, `private-wordset-fixture-counts.spec.js`,
and/or `teacher-fixture-cleanup.spec.js` are
selected. The teacher cleanup regression needs Chromium, which the wrapper
checks and installs separately from Local readiness. It runs
nested Playwright cases against data URLs to prove teardown after timeout and
partial setup failure. Each child owns a dedicated JSON report and strips
`PLAYWRIGHT_JSON_OUTPUT_FILE`, `PLAYWRIGHT_JSON_OUTPUT_DIR`, and
`PLAYWRIGHT_JSON_OUTPUT_NAME` inherited from its parent. The contract exercises
each setting and their combination while preserving a sentinel parent report.
It also uses an in-memory PHP double for the bounded teacher
seeder's ownership, publication and isolation-hook checks, without contacting
WordPress. The seeder establishes category ownership and text/text quiz settings
before inserting scoped words, then verifies published status and exact taxonomy
membership. The runner contracts use
temporary fixtures to verify live-database refusal, core-cache completeness,
option forwarding, failure propagation and lock cleanup; their tiny native PHPUnit case needs the PHP test
dependencies but never boots WordPress. Release contracts execute both builders
against disposable Git repositories and inspect archive bytes, required assets,
export exclusions and failed-output cleanup. They need Git, Bash and PowerShell
(`pwsh` outside Windows), and never run the publishing workflow. These checks
establish documentation and tooling contracts, not end-to-end WordPress behavior.
Fixture ownership contracts also exercise temporary request guards with a PHP
mock: exact token/action/POST/expiry checks, signup identity scoping, and cleanup
that preserves preexisting or changed files. The source/POT guard
also needs a locally available WP-CLI executable/PHAR; see the playbook for
discovery and overrides.

The isolated offline launcher spec also needs no WordPress server. With Chromium
already installed, run it from `tests/e2e` with
`node node_modules/@playwright/test/cli.js test specs/offline-app-shell-launcher.spec.js --reporter=line`.
It serves synthetic markup and loads the real local launcher/jQuery; the normal
E2E wrapper still performs WordPress readiness for this browser spec.

### WordPress integration tests

For the frontend manager and recorder tools, see
[`docs/FRONTEND_RECORDING_TOOLS.md`](../docs/FRONTEND_RECORDING_TOOLS.md) for source
owners and focused PHP/browser guards. The real-route browser smoke test is
`frontend-recording-tools-wp.spec.js`; it creates and cleans up a marked fixture
using WP-CLI and must run serially with other tests using the Local site.
Its completed-copy check verifies automatic dialog closure, restored editor
focus, one mutation, persisted recording ownership, and fresh source recordings
when the editor is reopened.

From plugin root:

```bash
tests/bin/run-tests.sh
```

Or:

```bash
cd tests
composer test
```

`composer test` now delegates to `bin/run-tests.sh` so the WordPress test-library compatibility patch and Local env autodetection are applied consistently. Prefer the wrapper over calling `vendor/bin/phpunit` directly.

If `WP_TESTS_DIR` or `WP_CORE_DIR` are missing or stale, `tests/bin/run-tests.sh` will try to repair the local WordPress test framework automatically by invoking `tests/bin/install-wp-tests.sh` before PHPUnit starts.
If the test database itself is dirty or bootstrap shows `Duplicate entry '1' for key 'PRIMARY'` in `wptests_terms`, rerun with `LL_TOOLS_RESET_WP_TEST_DB=1` to force `install-wp-tests.sh` to drop and recreate the local test database before PHPUnit starts.

## 4.1) One-command local flow (Local by Flywheel)

From plugin root:

```bash
eval "$(tests/bin/setup-local-env.sh)"
tests/bin/install-wp-tests.sh "$WP_TEST_DB_NAME" "$WP_TEST_DB_USER" "$WP_TEST_DB_PASS" "$WP_TEST_DB_HOST"
tests/bin/run-tests.sh
```

Or run all steps together:

```bash
tests/bin/bootstrap-and-test.sh
```

The regression wrappers prepare a matching registered Local site automatically
before a database, browser, or benchmark run. They verify the checkout's
`app/public` path against Local's registration and runtime configuration before
starting anything. Already-ready services take the fast no-op path; a site
already starting is allowed to finish. Existing Local sessions and unrelated
sites are left alone.

Automatic application launch currently supports Windows Node, including Git
Bash and WSL using `node.exe`. Other environments can use an already-open Local
API or start Local manually. This uses Local 9's loopback API, so an incompatible
future Local release may require updating the helper; authentication material
is kept inside the helper process and is never included in test output.

Configuration:

- `LL_TOOLS_LOCAL_AUTOSTART=0` disables the startup preflight for manually managed runtimes.
- `LL_TOOLS_LOCAL_START_TIMEOUT_SECONDS` sets the bounded startup wait (120 seconds by default; 1–600 accepted).
- `LL_TOOLS_LOCAL_APP_PATH` overrides the Windows Local executable path.
- `LL_TOOLS_LOCAL_USER_DATA` overrides Local's user-data directory.
- `LL_E2E_WP_ROOT` points WP-CLI-backed browser fixtures at an isolated WordPress
  installation. Set it together with `LL_E2E_BASE_URL`; otherwise fixtures use
  the WordPress root containing this plugin checkout. Do not mix one site's URL
  with another site's fixture database.

Playwright discovery, runner help, and the filesystem-only maintenance/startup
contracts do not start Local. PHPUnit discovery still loads WordPress and needs
the database, and `bootstrap-and-test.sh` always prepares it before installation.
Explicit targets that do not match this registered site retain
their existing runtime behavior. A startup failure stops the test command with
guidance rather than resetting a database or restarting healthy services.

The preflight checks the MySQL greeting, the site's configured internal
listener, and its canonical loopback router using a small static WordPress
asset. The browser wrapper then performs its existing single, longer
`/wp-admin/` warmup before timing tests. This avoids repeatedly launching slow
WordPress page requests while a site is cold. Concurrent helpers share one
temporary startup lock. If a runner is forcibly killed, the error identifies
the retained lock; remove it only after confirming that runner has ended.

If the site is running but the detected DB port still refuses connections, compare:

```bash
tests/bin/setup-local-env.sh
tests/bin/setup-local-http-env.sh
```

Some Local installs keep stale ports in `local-site.json`; inspect `LOCAL_DB_PORT_SOURCE`, this site's literal loopback `DB_HOST`, and the active runtime MySQL config (`.../Local/run/<id>/conf/mysql/my.cnf`) before temporarily overriding `WP_TEST_DB_HOST`.
`setup-local-env.sh` also exports `LOCAL_DB_PORT_SOURCE` and (when runtime detection succeeds) `LOCAL_ACTIVE_MYSQL_CONF` / `LOCAL_ACTIVE_NGINX_CONF` to show which Local runtime files were used.
It also exports `LOCAL_LIVE_DB_NAME` / `LOCAL_LIVE_DB_HOST` so `install-wp-tests.sh` can block accidental writes to the live site database.
If the WordPress test library itself is missing or incomplete, `run-tests.sh` now prints the broken paths and attempts a self-repair before it hands off to PHPUnit.
When the test runtime is Windows `php.exe`, the bootstrap now defaults to the Windows temp directory (`%TEMP%/wordpress` and `%TEMP%/wordpress-tests-lib`) because WordPress' own bootstrap checks are not reliable against WSL UNC paths.
Repeated repair attempts reuse cached WordPress archives in `/tmp` so the installer does not redownload core and `wordpress-develop` on every run. New downloads publish from a same-directory temporary file only after the transport succeeds with nonempty data; interrupted bytes cannot become a reusable cache entry.

## 4.2) Using a `.env` file

Copy defaults:

```bash
cp tests/.env.example tests/.env
```

Then edit values (DB/paths/PHP binary) and run:

```bash
tests/bin/run-tests.sh
```

When you run `eval "$(tests/bin/setup-local-env.sh)"` first, exported vars take precedence over `.env`.
`tests/bin/run-tests.sh` now also auto-refreshes Local DB/PHP helpers when it can detect this Local site, so stale `.env` DB ports should no longer block PHPUnit bootstrap by default.
If you need to keep a custom non-Local setup, set `LL_TOOLS_SKIP_AUTO_LOCAL_ENV=1` before `tests/bin/run-tests.sh`.

## 4.3) Run a specific test file

PHPUnit accepts either path style:

```bash
tests/bin/run-tests.sh tests/Integration/UserProgressSelfCheckSignalTest.php
tests/bin/run-tests.sh Integration/UserProgressSelfCheckSignalTest.php
```

For the database-free core full-catalog locale gates, run:

```bash
php scripts/check-i18n-source-pot.php
php scripts/check-public-i18n.php --full-catalog=tr_TR --fail-on-missing --details --json
php scripts/check-public-i18n.php --full-catalog=de_DE --fail-on-missing --details --json
```

The source-POT guard asks WP-CLI to extract into the system temporary directory
and compares canonical context/msgid/plural keys **and normalized source-reference
sets** without changing `languages/`. Line-only source movement must refresh the
POT before selecting public strings: the public manifest joins these locations
to current function boundaries, so key equality alone is insufficient.
It resolves an explicit readable `WP_CLI_PHAR` first, then an explicit `WP_CLI`
executable, then a readable Local-bundled PHAR, and finally `wp` on `PATH`. If
autodiscovery is unavailable, choose one override for the current PowerShell
session before running the guard:

```powershell
$env:WP_CLI = 'C:\path\to\wp.bat'
# Or, instead of WP_CLI:
$env:WP_CLI_PHAR = 'C:\path\to\wp-cli.phar'
php scripts/check-i18n-source-pot.php
```

`WP_CLI_PHAR` must name a readable file and takes precedence when both
overrides are set. `WP_CLI` should name one executable or command, not a
shell command containing multiple arguments.

The locale checks treat missing, blank, partial, fuzzy, stale, duplicate,
structurally invalid, or uncompiled current POT entries as failures. They
compare compiled MO and PHP messages with each PO;
`PublicUiTranslationManifestTest.php` also verifies that every active entry for each locale configured under
`core_full_locales` in `languages/tier2-public-ui-sources.php` reaches the
compiled runtime catalog.

## 4.4) Run focused multisite coverage

The multisite config defines `WP_TESTS_MULTISITE` before WordPress test
bootstrap. Pass it through the normal wrapper so Local environment detection,
database safety checks, locking, compatibility patches, and temporary PHPUnit
cache handling remain active.

From Git Bash or WSL:

```bash
tests/bin/run-tests.sh --configuration tests/phpunit.multisite.xml.dist Integration/MultisiteRegistrationAndMaintenanceTest.php
```

From PowerShell, invoke the same wrapper through Git Bash:

```powershell
& 'C:\Program Files\Git\bin\bash.exe' tests/bin/run-tests.sh --configuration tests/phpunit.multisite.xml.dist Integration/MultisiteRegistrationAndMaintenanceTest.php
```

Do not run single-site and multisite PHPUnit commands concurrently: they use
the same configured test database and lock.

## 5) What the PHPUnit suite covers (high level)

For the current inventory, run:

```bash
find tests/Integration -maxdepth 1 -name '*Test.php' | sort
```

- Audio recorder role creation and required capabilities.
- `ll_tools_user_can_record()` permission behavior.
- `WordsetIsolationMigrationTest` verifies version-4 replay into the durable version-5 migration, bounded keyset batches, exact checkpoint persistence, no-wordset skips, all-or-nothing category/image copies, independent explicit category assignments, expansion only into actually added runtime wordset scopes, full source-by-wordset migration expansion, unrelated slug-collision rejection, complete discovery/preflight of every category-bearing user store, category-family-preserving global goal repair without preferred-wordset cross-products, byte-for-byte preservation of confirmed-deleted/no-family category and prompt-card progress, authoritative-owner repair for a surviving category-progress copy whose deleted source leaves its stored wordset without a target, current-row remapping through complete targets, fail-closed taxonomy/family/source-error handling that cannot write an empty progress store, exact recommendation-deferral re-keying with explicit legacy-drop policy, CAS user repair, oversized option-rule rejection, failure retry behavior, nested deferred-queue preservation, suppression of eager unbounded category maintenance, a new migration-owned reconciliation generation before each publication, retry/lock/partial-scheduling durability, rejection of scoped vocab workers, tagged complete cursor-zero generated-page passes after pre-existing workers finish, stranded-child event repair, supervision through exact child completion, and completed-state persistence before lease-fenced target-version publication.
- The same migration coverage verifies that queue/last hints referencing a definitely deleted category are discarded whole while lookup and live owner/source failures remain fail-closed, valid siblings are remapped and re-signed, and runtime getters self-repair through exact-value CAS without overwriting raw-SQL-simulated concurrent queue/last refreshes hidden behind a stale object cache. Oversized queues remain stored but return an empty runtime view and fail bounded migration preflight; the exact write snapshot is re-preflighted, and a lookup failure that appears only during repair still stops the user phase without writing.
- `OfflineAppSyncTest` verifies the full InnoDB column/index contract, indexed per-session authentication, exact-hash touch/revocation fencing, transactional eight-session eviction, raw-snapshot CAS for bounded legacy user-meta import, CAS-safe legacy revocation, table-first authentication, and fail-closed conflict behavior. It also proves offline sync rejects more than 200 events before authentication, counters, or mutation; sync/logout reserve their stable IP scope before a parsed user/session token scope; malformed envelopes never create token counters; secret rotation cannot evade admission; and partial reservations leave no zero-valued option rows.
- `SchemaMaintenanceAdmissionTest` verifies stale offline-session, learner-progress, dictionary, wordset-category-search, and image-match schema markers cannot issue `SHOW`/`CREATE`/`ALTER` from a denied public request boundary; each path coalesces a trusted WP-Cron repair instead. It also verifies expired installer leases use atomic compare-and-swap takeover and exact-value release so an older owner cannot delete its replacement.
- Recorder integration coverage verifies the recording interface renders bounded identity-free queue-summary shells and button cards with counts/previews while resolved empty categories disappear; the no-category shortcode query-shape regression forbids the legacy uncached relationship-wide discovery scans. The manager's normal visible overview always selects one assigned recorder and streams the complete compact catalog; hidden overview retains bounded recorder paging, and focused category/hidden item views retain bounded item paging. The manager stream performs zero cold summary refreshes during PHP render, uses neutral identity-free shimmer shells plus lightweight hidden identity markers for unknown work, exposes only an error-state Retry control, and never labels a shell that may disappear and be replaced at the same grid position. A complete scope manifest renders unchanged known-positive cards in canonical order without summary AJAX; one stale category is isolated to one bounded request batch while the other manifest entries remain reusable. Focused coverage also proves each batch reuses one complete-catalog manifest scope/generation and compacts aggregate entries to exact counts plus two-item previews while the richer per-category durable cache remains authoritative and newer-source fencing is preserved. Recorder stream generations and manifest identities change for ordered category identity/scope changes but remain stable across ordinary per-category content invalidation so later resource-safe batches do not restart the overview. Category-classified hide/unhide mutations invalidate only affected summaries and manifest entries rather than rotating a whole-recorder hidden signature. Completed target summaries also invalidate and rebuild when a wordless image's sibling category changes privacy/scope or is deleted, because that sibling can change the image's effective recording-type union. A same-user admin-to-recorder demotion regression proves the user-scoped catalog, category map, scope manifest, and completed summary all stop reusing private category names, counts, and previews.
- `WordsetPageCategorySearchIndexTest` verifies the public category-search materializer installs only after schema/primary-key readback, migrates idempotently to generation-scoped rows, advances with bounded ID-keyset batches, chunks relationship and byte-limited writes, resumes durable state, rotates generations on expired-lease takeover, hides late stale rows, fences publication with an exact-owner lease and dependency-signature/generation CAS, backs off failures without a hot cron loop, uses locale-independent normalization, and returns direct bounded matches without hydrating the complete wordset. Its dedicated per-wordset source epoch advances exactly once for published title/status, current/legacy translation, direct category/wordset replacement/add/remove, hard deletion, and bounded category deletion (including old/new wordset scopes); unused category deletion is a no-op, oversized/incomplete scope uses the unknown-source sweep, and deleted wordsets remove their epoch option. Audio/transcription/review edits, category label/parent edits, generic quiz epochs, and broad category/wordset cache epochs leave that dependency and scheduling state unchanged. It also verifies staff can find cards through pending `recording_text` using bounded published word/audio candidates without exposing the transcription, scanning for queries shorter than three characters, or changing anonymous results. Controlled numeric fixture identities keep the two-character transcription-only no-match probe deterministic; the same test verifies the three-character boundary and preserves ordinary short title/translation matches.
- `PublicStaticCacheTest` verifies the exact one-shot `ll_category_search_recovery=1` marker cannot read or capture public static HTML and uses the private/no-store recovery policy; nonmatching marker values remain ordinary query noise. It also covers protected lessons with valid unlock cookies, exact-owner takeover/release, database fence failures, scoped generation invalidation, mid-publication lease turnover, shared-reader/exclusive-writer exclusion, bounded lock stripes, quarantine ownership, and generated-file schema cleanup. `DictionaryFeatureTest` covers protected public entries versus explicit staff editing and anonymous browse/detail behavior. Browser coverage separately verifies the 120-second bounded durable-preparation retry, manual pathname-only recovery, and removal of only the recovery marker after fresh page load.
- `LocalePreferenceTest` verifies locale actions use paired POST locale/nonce values with POST-over-GET precedence, clean valid/invalid POST redirects, method/source mismatch rejection, signed legacy GET compatibility, and form markup with no crawler-followable locale links. `DictionaryFeatureTest` separately proves static-cache nonce placeholder refresh remains correct when the nonce is stored in a hidden form field. Browser coverage verifies the More control focuses the first secondary submit button and that the button submits the paired locale/nonce fields by POST without locale action anchors.
- `PublicStaticCacheTest` also guards finite canonical display variants, ignored selector noise, unsupported/nonscalar/oversized selector bypass, and atomic cross-key client/site cold-work admission. Refusals release the exact rebuild owner; completed/stale hits preserve their cheap path.
- `VocabLessonPasswordAccessTest` covers current password refusal before warm/deferred/paged grid access, guest-nonce insufficiency, the bundled template's fallback/print boundary, and valid unlock-cookie access. `PublicStaticCacheTest` separately guards password-bearing HTML exclusion from shared static files.
- `VocabShortcodePrivacyTest` covers `[word_grid]` explicit wordset and unscoped IDs plus `[word_audio]` selectors, accessible shared memberships, assigned private-scope access, and fail-closed membership/visibility/metadata errors that recover on retry. The shared `ll_tools_filter_viewable_vocab_posts()` path batches relationships rather than querying once per selected word.
- `VocabLessonDeferredGridTest` verifies the deferred shell exposes the exact cached expected lesson count while hydrating content for only the first six cards, keeps specific wrong-answer counting category-scoped, and bounds large-category placeholder DOM with one remainder card. An incomplete targeted count fails closed with a retryable HTTP 503 before the legacy full-category query can run. Its staff regressions prove large lessons scan and render in bounded pages, keep per-user order state separate from public state, retain drafts, preserve missing-media warning cards in candidate-specific page renders, and replace repeated hidden editor/category catalogs with lightweight detached-editor triggers.
- `UserStudyAnalyticsTest` verifies logged-in multi-category launch plans apply exact `new`/`studied`/`learned`/`starred`/`hard` progress criteria over the explicit `selection_ids_only` analytics scope, accept a bounded exact-candidate snapshot while still intersecting it with current renderable wordset/category membership, and keep that launch-only path out of the full category-card catalog without narrowing the legacy ID-inclusive analytics contract. Membership or progress-query failures remain retryable AJAX errors instead of successful empty selections. Plans preserve every matching word exactly once across successful balanced category-aware transport chunks, widen sparse tails only to the hard category cap, return a typed fail-closed error when an even sparser layout cannot form valid rounds, enforce per-chunk word/category caps plus nonce and wordset access through the AJAX route, and leave media hydration to the current candidate-specific chunk. Learning coverage also enforces effective-presentation-compatible 8-15-word chunks, including audio-to-text fallback, exact target/filler separation, and global filler matching that reserves shared words for constrained compatibility groups. Zazaca-scale regressions cover 210 saved categories, a 207-category/2,714-candidate exact planner, bounded SQL, zero full-catalog rebuilds, complete unique chunk coverage, and a one-category opening chunk. They also enforce the narrow starred-ID read and a user-invariant, schema/epoch-keyed presentation cache. The deterministic presentation-map regression requires one bounded warm lookup with zero per-category resolver calls, keeps fallback metadata intact, preserves stale-row invalidation across partial primes, validates source and aggregate aspect-version changes including a concurrent bump, and proves cache-write failure cannot poison the current launch. `WordsetPageDeferredStudyCatalogResourceTest` crosses the real Progress-render-to-later-request transient boundary and enforces the same bounded launch lookup. Browser coverage requires the popup/loader in the original click turn, keeps the same modal through ID lookup, planning, bounded hydration, and widget commit, and proves Close/Escape aborts the active request and allows an immediate non-overlapping retry.
- `CanonicalWordImageReadPathsTest` and `VocabLessonPromptCardCountTest` verify compact image-qualified vocabulary counts materialize the target-wordset copy-source set instead of correlating it per word, preserve direct/linked/copy semantics (including prompt-card fallback), ignore foreign or isolation-disabled copies, and never create a missing copy during an aggregate read.
- `VocabLessonDeferredGridTest` additionally requires atomic cold-page client admission before preparation, default budgets sufficient for bounded large-lesson completion, cached page hits before order scans/admission, and retryable failed durable checkpoints without falsely acknowledged progress. Incomplete visibility returns typed HTTP 503 and cannot publish an empty small-grid/page cache; explicit retry can recover.
- `WordsetPageSavedSortInitialChunkTest` verifies that a 227-category saved metric sort preserves canonical initial/lazy offsets while analytics is deferred, retains the client sort preference, keeps the full localized runtime config under its sparse-payload budget, and performs no full metrics-collector or `word_audio` hydration.
- `WordsetPageLazyCardsAjaxTest` verifies lazy category shells are ID-only ordered references into a sparse complete registry, explicit negative capability/progress state survives compaction, Genç-scale registry JSON stays bounded, and lazy payload persistence failures retain a complete non-AJAX fallback.
- `WordsetSettingsCustomUiTest` verifies the settings hub uses a cheap Advanced summary without entering the flashcard category-ordering catalog or answer-option preview sampler, while the opened Advanced tool keeps its dedicated runtime.
- `WordsetGamesTest` verifies learner Line-Up availability and launch logic clamp hostile minimum/scan filters, stop saved-order iteration at the bounded prefix, use published-word eligibility consistently, expose exact-versus-lower-bound configured counts, hydrate only capped candidates, and propagate category-discovery and saved/default SQL failures as retryable `source_incomplete` catalog and AJAX responses instead of empty/not-configured results. This proves bounded processing and candidate hydration, not bounded physical hydration of a legacy serialized termmeta order; the normalized-storage migration is tracked in `MAINTENANCE_BACKLOG.md`.
- `VocabLessonCategorySettingsTest` verifies every shared category-settings route enters the same target lock and transactional revision protocol, including reference-counted same-connection lock reuse, nested savepoints, reconnect invalidation, stale-revision rejection, rollback on term-meta write/readback or commit failure, and deletion exclusion. It also proves durable jobs validate all category metadata before their first write, acquire multi-category locks in sorted order, commit each complete category-detail chunk atomically, defer hooks until commit, preflight Line-Up remaps, reject malformed or incompletely mapped IDs, preserve omitted Line-Up state, and never adopt a duplicate winner. `CategoryMaintenanceDeferralTest` proves thrown and ordinary `WP_Error` failures remain queued, clear only the failed stage marker, and schedule both bounded reconciliation passes; full-sync requests preserve active worker cursors, retain forced quiz orphan cleanup while coalescing, survive worker-event scheduling failure, and then launch fresh cursor-zero quiz and all-enabled-wordset vocab passes without daily safety-net pass chaining.
- `AssignExistingCategoryCollisionImportTest` verifies assign-existing full imports use exact wordset-owned category slugs, preserve foreign and same-name/different-slug categories, and track only newly inserted categories for undo.
- `WordsetCategoryOrderingAtomicSaveTest` verifies the frontend Advanced and legacy taxonomy forms validate category registries, prerequisite payloads, and cycles before changing ordering meta; preserve all three category-ordering keys on rejection; roll back all earlier writes after a later meta failure; keep unrelated settings; and show a partial-success warning.
- `WordsetButtonsShortcodeTest` verifies initial renders perform no inline eligibility scan. A complete anonymous generation publishes a durable last-exact manifest containing only positive public membership and lesson-count order; rebuild shells intersect that manifest with current visibility and re-resolve current labels, canonical URLs, privacy, and button images rather than trusting stored card metadata. Manifest-backed rebuilds show the current image cards at stable final geometry with only the count pills hydrating, while a cold context without a manifest or authorized private navigation shows a fixed three-card skeleton. Hidden/deleted terms fail closed immediately, new or previously empty public terms wait for exact proof, and incomplete counts never update the manifest or publish as authoritative membership, order, counts, exact HTML, or LKG HTML. An assigned Word Set Manager retains an authorized private wordset as a hydrating, usable card while exact user-scoped counts rebuild, including when the public manifest is absent; `manifest_found` stays false, incomplete visibility reads fail closed, and no provisional count is published. An unassigned logged-in user never receives that term. Incomplete signed-in generations retain the nonce-protected bounded loader and may use only the safe public fallback plus private terms freshly authorized for that viewer; private markup is never written to shared storage. Anonymous Elementor pages pre-enqueue the inert refresh runtime from the page-scoped layout metadata so a cached incomplete shortcode-widget fragment cannot leave its count pills shimmering without a status consumer. Cold anonymous generations remain non-cacheable and use expiring context-bound status tokens; the rate-limited public action accepts no caller-selected scope and globally admits at most one bounded builder batch per exact context/window, so it can make progress without relying solely on cron while duplicate callers receive retry timing. Only epoch-fenced complete public cards/manifests publish, and authoritative complete-empty generations remain empty.
- `RankedWordListShortcodeTest` verifies numeric rank ordering with an ID tie-breaker, exact-category filtering, one hard-capped page per query, independent list-scoped pagination, page-scoped bulk audio collection, public asset detection, and the bounded idempotent ID/title rank-row importer.
- `ContentLessonIndexShortcodeTest` verifies exact wordset/category scoping, list-specific bounded pagination and hard caps, completion display, exact legacy source/category/default-wordset contract backfills, write-free idempotent reruns, safe cached-link/signup rendering, migrated prerequisite/dependent shims, and nonreplacement of shortcode tags still owned by the legacy plugin.
- `ContentLessonProgressTest` verifies completion normalization and compare-and-swap writes, guarded request/readback behavior, privacy export/erasure including explicit usermeta delete/readback failure rollback, bounded prerequisite/dependent rows, article settings and template rendering, cycle rejection, and fail-closed identity/relationship reads.
- `LegacyContentLessonMigrationTest` verifies bounded lesson/relation/completion pages, exact source and target snapshots, idempotent replays, collision-safe link rewriting, status/wordset preservation, completion audit fencing, and retryable fail-closed query paths.
- `SemanticMarkShortcodeTest` verifies the class-only semantic mark renderer, exact legacy color aliases, nested shortcode sanitization, valid inline output, asset detection, and the documented visual contract.
- `WordGridCategoryEditTest` verifies a scoped category edit and selected-state read replace/show only the current wordset's assignments even when another wordset owns the same isolation source, and that explicit category writes do not cross-expand valid owned families.
- `ll_enqueue_asset_by_timestamp()` registration/enqueue + filemtime versioning.
- API settings capability default + filter override.
- `[flashcard_widget]` primary render path with localized categories and deferred
  initial word rows.
  - `FlashcardWidgetFlowTest` also guards single-owner data/message localization and the dependency edges that make those globals available before startup consumers execute; the base test harness clears those plugin-owned localization slots between simulated requests because core `WP_Scripts` otherwise persists them across PHPUnit cases.
- `FlashcardPayloadMaterializerTest` verifies a cold category advances through
  bounded ID-keyset batches without `OFFSET`, publishes only after completion,
  pages the immutable generation through signed cursors, rejects tampering and
  signature-drift cursors, keeps dependency signatures payload-schema-driven
  instead of release-version-driven, adopts only an exact recognized legacy
  release signature without changing the completed generation or its rows,
  redacts speaker identifiers at the public AJAX
  boundary, keeps private wordset/category support out of public rows, holds a
  scope lease across each bounded page read, exact-generation-fences cleanup,
  sweeps old rows whose state disappeared after a lost lease, and prevents
  queued workers from reviving missing or retiring state. Its fixed option-row
  reader returns no cursor, waits for a completed generation, excludes target
  aliases, and caps useful same-scope distractors at 12.
  It also verifies bundled public locales absent from WordPress core language
  packs remain allowlisted and materialize under their own locale, unsupported
  and planned locales stay denied, and installed-language enumeration remains
  unchanged. Mixed nested locales, switch-entry exceptions, failed builders,
  and restoration-hook failures preserve the caller's locale context and
  unconditional user/lock cleanup.
- `QuizPagesShortcodeCatalogTest` verifies durable keyset catalog generations, stale-serving and usable-snapshot rules (including empty stale snapshots), epoch-drift recovery without resetting the only valid compatible partial generation, plugin-versioned builder fencing, worker-side suppression of every per-category derived transient namespace, early unrelated-cron suppression, and signed bounded no-JavaScript continuation.
- Recorder "new word" flow (`ll_prepare_new_word_recording_handler`) creating draft words and categories with recording types.
- Word publish guard that blocks publish without `word_audio` when category config requires audio, and allows publish otherwise.
- Bulk translations security guards for fetch/save/migrate handlers (per-post edit checks, non-editable skips, mixed selections).
- `WordAudioBulkRecordingTypeEditTest` verifies selected-row state is byte/count/shape and canonical-ID bounded before post or taxonomy hydration, inaccessible recordings are excluded, any eligible-row taxonomy failure invalidates the complete response, uniform versus mixed recording-type sets are distinguished, and explicit bulk replacements or clears preserve capability checks.
- Legacy Word Images fixer batching, durable cursor readback, and scan-free page rendering.
- Dictionary import/search regressions including grouped senses, multilingual gloss columns, source/dialect attribution filters, snapshot override/undo flows, and shared-entry wordset scope refreshes.
- `DictionaryBrowseLookupTest` covers Unicode initial-bucket parity, selective
  reads beyond 1,500 nonmatches, absent buckets, backfill readiness, and failed
  completion checkpoint recovery. `AiCrawlerSupportTest` covers uncached source
  failures, fresh epoch fences, cold-build budgets, exact-owner leases, and
  inexpensive cached/HEAD responses. `ExpiredTransientMaintenanceTest` includes
  the crawler admission and build-lease namespaces, exact oldest-first selection
  across overlapping/literal-covered prefixes, expiry ties, raw timeout values,
  escaped wildcard/case semantics and byte accounting. Delayed-selection cases
  prove that the soft runtime deadline permits one conditional attempt before
  stopping, while a concurrently renewed first candidate remains untouched.
- `WordCopySplitTest::test_split_refreshes_cached_audio_in_every_source_wordset`
  warms a second source wordset before moving a recording and proves that its
  refreshed payload contains only the recordings that still belong there.
- `UserProgressPracticeRecordingTypesTest` and
  `VocabLessonTermTaxonomyCacheTest` cover request memoization when fixture IDs
  are reused. They prove fresh recording types and scoped counts after the
  simulated request boundary while preserving within-request memoization and
  persistent cache behavior.
- `SimulatedRequestBoundaryTest` checks that the same boundary clears the
  previous PHP response status. `PublicStaticCacheTest` checks the unset-status
  fallback in a fresh PHP process.
- Teacher-class integration coverage observes the legacy admin query shapes, proving bounded plus-one class/account pages, deterministic ID tie-breakers, globally ordered bounded learner-progress hydration, empty/stale-page normalization, continuation links, redirect-state preservation, and exact-owner deletion barriers under interleaved membership writes. `UserProgressReportTest` covers 100-user SQL word aggregation plus the independently keyset-paged per-learner fallback, its page/default/hard scan caps, current audio-requirement resolution, typed source/cap/lookup failures, and rejection of partial teacher summaries. `UserProgressPracticeResultTest` separately proves canonical formative result storage, the 16 KiB SQL payload guard, the default 500+1 per-learner scan, adaptive two-to-one learner batching under the approximately 24 MiB query budget, and `query_failed` propagation to translated unavailable cells rather than false zero data.
- `LmsAssignmentFoundationTest` covers exact InnoDB schema/readiness and public schedule-only admission, bounded private manifests, immutable publication, class owner/member/window/attempt fences, idempotent first answers and finalization, server-derived scoring, first/latest/best grade selection, real-commit versus nested-savepoint delivery scheduling, and bounded privacy export/erasure.
- `LmsGradeDeliveryTest` covers strict adapter and hash-only mapping contracts, verified assignment-schema-marker admission plus learner-row/current-fence locking for direct identity and recipient writers, nested-savepoint rollback, deterministic delete/write interleavings, no-destination finalization, deduplicated/corrected-grade enqueue, exact-owner leases and takeover, stale-grade suppression, bounded retry/`Retry-After`, diagnostic redaction and response-body rejection, repair/runtime rescheduling, the twenty-row worker cap, neutral exports, and no-network erasure that preserves live-leased audit rows.
- `GoogleClassroomFoundationTest` uses mocked fixed-origin HTTP only. It covers authenticated credential envelopes, one-use OAuth state/PKCE, least-privilege scope and redirect checks, scheduled bounded OAuth-state retention, owned encrypted connections, account-deletion fencing, bounded active-course pagination, exact disconnect/privacy behavior, disabled writes, database-authoritative DRAFT CourseWork/readback, unambiguous submissions, and forged/stale-grade rejection before `draftGrade` PATCH.
- `LmsRestApiTest` covers teacher/learner route separation, authentication/capability gates, the 32 KiB JSON ceiling, unknown/correctness/score-field rejection, and stable REST error statuses. The learner finalize route accepts no client score.
- `LmsPrivacyLifecycleTest` covers explicit exporter/eraser errors, error-detecting current usermeta reads and delete/readback rollback, preservation of the external Favorites value with an LL-owned no-replay marker, exact-owner manual-erasure call leases, continuation handoff and abandoned-job recovery, per-user deletion tombstones through WordPress's post-delete hook, stale-cron no-recreation, bounded runtime continuation recovery, and reactivation rescheduling for already-pending grade deliveries. Deleted-account cases additionally cover verified-empty completion with real isolated MyISAM storage, retained-data/read-error safeguards, and durable engine backoff respected by workers/resumers. `PrivacyCleanupHealthTest` covers administrator-only Site Health registration, bounded queue sampling, due/deferred status, escaped storage details, and read failures that never become successful-empty reports. `MultisiteRegistrationAndMaintenanceTest` additionally proves network-wide cleanup, durable site-local post-delete continuation while the global account remains, and membership-based recovery from a transient post-marker write failure.
- `PublicAjaxResourceGuardTest`, `SecurityHardeningRegressionTest`,
  `DictionaryFeatureTest`, and the flashcard regressions cover atomic anonymous
  miss budgets, including non-overwriting concurrent weighted first creates and
  one bounded retry when zero-counter cleanup wins the increment race. SQL
  failures remain fail-closed. They also cover exact-owner per-client leases,
  same-query cache waits, bounded
  candidate input, the separate materialized-page request budget, serialized
  multi-category hydration, retryable warming responses, response-only progress
  overlay, speaker-ID redaction, quiz-eligible option-pool refill past earlier
  invalid rows (including canonical prompt-card answers), completed-generation
  fallback after a fast-window underfill, and cache-hit bypass behavior.
- `LoginWindowLoginTest`, `LoginWindowRegistrationTest`, and
  `OfflineAppSyncTest` cover the same fixed-window atomic admission contract for
  public authentication/sync, exact-reservation refunds, raw byte bounds before
  password hashing or registration lookup, one bounded username-collision
  query, stable generic rejected-request feedback, one-shot ordinary feedback,
  and bounded normalized redirect payloads. Lazy-card and vocab-grid integration
  coverage protects their dual-scope cold-miss reservations and exact-owner
  build leases.
- `AutomationRestApiTest` covers aggregate report-summary counts plus bounded review-note and cross-post-type interlinear pagination; interlinear list payloads are omitted by default while exact-lesson reads retain the payload-on default.
- `MutationJobReliabilityTest` covers import and metadata job connection ownership, canonical ID aliases, fresh state reads, exact-value checkpoint/deletion fences, interrupted-step recovery, and failed POS writes preserving grammar. Use it with `AdminImportAjaxJobFlowTest`, `MetadataUpdateBatchJobTest`, and `ImportHistoryUndoTest` when changing the shared mutation-job helper.
- `CliResumePlanTest` covers resume-file operation/site identity, malformed and legacy-state rejection, and frozen original targets when missing-field filters shrink. The CLI dispatcher and `WP_CLI::error` wiring remain source-reviewed; these tests exercise the shared helpers.
- `WordsetManualOrderingResourceTest` checks grouped first-lesson-date selection, valid GMT/local-date semantics, duplicate metadata, 200-category query chunks, no lesson post/meta hydration, uncached failed reads, and no lesson-date query for a complete saved order.
- `RestPasswordAuthAdmissionTest` covers coarse direct-peer plus peer/login raw-password admission, rotating-login resistance, generic failures, successful reservation refunds, and cleanup namespace registration. It also covers application-password re-resolution after an anonymous bootstrap lookup, priority over saturated raw admission, successful raw authentication after core rejects the application-password interpretation, security-hook rejection, and recursion-guard cleanup after an exception.
- `PublicStaticCacheTest` verifies front-end login/register/feedback query presence bypasses both warm public-cache reads and cold captures, emits a private `no-store` policy, preserves the ordinary baseline cache, and keeps the plain anonymous wordset route cacheable.
- `DictionaryPublicFilterBoundsTest` covers byte/cardinality/shape admission for all public dictionary query arguments, including the canonical and legacy entry-ID aliases, early AJAX rejection, safe static-cache defaults, and normal bounded cache hits. `BulkCategoryEditHelperTest` and `WordAudioBulkRecordingTypeEditTest` apply the same pre-hydration and canonical-ID discipline to admin selected-row collections and reject partial taxonomy state after any eligible-row read failure.
- `MediaProxyFallbackCacheTest` covers bounded disk fallback storage, stale/contended service, failure backoff, exact-owner publishing, cache pruning, and attachment/scheduled cleanup.
- `UserProgressRetentionTest` covers primary-key-bounded activity-retention batches, fixed high-water generations that cannot be starved by continuous inserts, advisory-lock overlap exclusion, cursor/continuation progress, preservation and later revisiting of fresh rows, ceiling/candidate read-error fail-closed behavior, deactivation cleanup, and the hard batch cap.
- `WordsetProgressLoadingShellTest` verifies the deferred Progress page initially renders accessible 14-day graph and category/word table skeletons, including representative thumbnail/icon placeholders, without claiming that pending analytics is an empty result.
- `wordset-page-progress-loading.spec.js` also guards repeated desktop/mobile document scrolling through word pages: continuations retain existing row nodes and scroll position, preserve sort order, and leave loaded rows usable after a failed page request.
- `UserProgressSchemaTest` and `UserProgressAtomicityTest` cover full progress-table column/index verification and repair, current installed/verified marker publication, marker-only runtime admission without repeated schema inspection, InnoDB preflight, and transactionally atomic ledger/derived writes. A failed full-width event-UUID index repair must leave the markers unpublished and block batch, server, and offline event mutations with retryable `progress_schema_unavailable` state while state-only offline sync remains available.
  Schema implementation lives in `includes/user-progress-schema.php`;
  `UserProgressRecommendationTest` exercises the queue/deferral/planning helpers
  in `includes/user-study-recommendations.php` through their existing callable
  APIs. Both modules load through `user-progress.php` at the original boundaries.
- `TeacherClassesTest` also injects failed initial and verification metadata
  reads into small-class membership mutations. Both sides must roll back,
  unrelated memberships must survive, and retry must observe fresh metadata.
- `UserProgressEventPayloadGuardTest` covers the exact encoded 64 KiB limit,
  depth and dynamic node ceilings, JSON escape expansion/non-finite values,
  post-enrichment rechecks, the strict per-event first-party key unions,
  cross-event/unknown-key removal, canonical nested gender and Practice-result
  data, identity-storage opt-in, and a supported 1,000-category Practice
  completion payload. `OfflineAppSyncTest` also verifies that stale journals
  containing removed extension keys are processed and acknowledged instead of
  entering an endless retry loop.
- `ExampleSentenceMigrationBatchTest` covers durable word/recording keyset batches under one hard work budget, cursor advancement only after a word completes, continuation/completion publication, and source-read retry without cursor loss; `ExampleSentenceMigrationCapabilityTest` keeps automatic startup restricted to administrators.
- `WordsetPageInactiveCategoryCardsTest` covers persisted preview cursors, same-item retry, bounded continuation, contention, and exact-owner lease renewal/release; `WordsetPageWarmLessonMapTest` covers single-owner rebuilds and immediate last-known-good service.
- `FlashcardShellRendererTest` and `QuizPagePostTypeTest` cover shared/standalone dialog semantics and translated iframe recovery configuration.
- `SecurityHardeningRegressionTest` covers the hosted-STT pre-read and bounded-read audio-size ceiling plus Audio Processor delete veto preservation, user-scoped idempotent receipts, durable non-autoloaded post-delete cleanup journals, delayed retry after short receipt expiry, retained cleanup-failure state, exact-owner lease takeover/release, and post-first/file-second deletion ordering. `AudioProcessorQueuePaginationTest` covers signed user/tab keyset cursors with the legacy direct deep-page fallback.
- `InternalReviewNotesTest` covers bounded compare-and-set retries, same-key conflict detection, different-key preservation, idempotent retries, and failed-write readback for text-document review notes.
- `VocabLessonCategorySettingsTest`, `WordsetTemplateBundleImportExportTest`, `AssignExistingCategoryCollisionImportTest`, and `ImportMetaKeyFilteringTest` cover exact-provenance category creation, concurrent duplicate-winner rejection, verified rollback/retained Undo evidence, forced template ownership with global isolation disabled, canonical imported settings, whole-chunk category rollback, deferred post-commit hooks, flat canonical Line-Up IDs, and checked regular term-meta deletion/add/readback with error propagation. `ImportHistoryUndoTest` covers fail-closed caller-owned attachment transactions; verified post, revision, relationship, comment, and taxonomy-count cleanup; idempotent counters; pre-thumbnail attachment evidence; transactional attachment file journals plus worker scheduling; retained unlink failures; and real top-level commit-to-worker recovery.
- `AdminQuizCountSnapshotTest` drives the cron entry point through bounded category/raw-item and draft/prompt-reference phases; it compares the completed result with the explicit Words filter and guards pending notices, viewer/epoch freshness (including unpublished content), read/cache/checkpoint failures, reentry and scoped cron cleanup. A failed primary count epoch advances its own fallback; callback-reported source errors must evict touched caches before retry. Real registered-hook cases guard the 20-step cron driver, its two-second deadline checked between steps, failure stop and continuation while direct calls stay one step.
- `WebpOptimizerSummaryTest` drives the global-notice background summary through bounded image pages, exact viewer visibility, checkpoint/read failures, deleted-viewer races and bounded cron delivery. `ImageWebpOptimizerAdminTest` and `image-webp-optimizer-mutations.spec.js` cover the explicit optimizer's resumable queue, sorted pages and stable bulk selection. Summary repair uses its separate one-hour TTL. The completed queue retains two minutes.
- `AutomationTranslationLessonLookupTest` checks a 251-lesson catalog, category ownership and word relationships, page order, invalid cursors, and retryable read failures. `AutomationRestApiTest` covers the original unpaged API and translation writes.
- `PublicStaticCacheTest` checks private storage, missing mounts and access-rule preservation for both HTML caches. `DictionaryFeatureTest` checks single-owner cold misses and which variants are eligible for disk storage. See `docs/CACHE_FOLLOWUPS.md` for separate host verification.
- `ImageAspectNormalizationEligibilityTest` checks the canonical ratio fast path, non-image gate, unconfigured detection and failed-meta cache recovery without whole-category statistics work, plus bounded post/meta hydration and incomplete-statistics retry. Its compact catalog snapshot contracts cover cross-request/user reuse for equal category scopes, live configuration gates, authoritative version synchronization and publication fencing, and incomplete-source retry. The catalog bypasses expired per-category transients while default callers still persist them.
- `ContentRoutesTest` covers fixed canonical rules, bounded legacy compatibility, real-path precedence, query fallback and current privacy/publication. Validated redirects bypass static HTML lookup, cold-build quota and rebuild leases even under exhausted admission or existing legacy HTML; canonical/nonredirect and access guards retain their behavior. The private-wordset browser case exercises canonical navigation and authorized legacy redirects without relaxing outsider/guest assertions.
- `IpaKeyboardInventoryTest` drives whole-wordset IPA snapshot preparation; detached modals and admin pages share the same complete inventory, preserve compatible data through retry, and keep manual symbols/maps/blocklists live.

- `IpaKeyboardAdminAjaxTest` keeps the global review/validation aggregate equivalent with duplicate flags, multiple validation rows and private wordsets; candidate pruning must retain any matching state rather than select one serialized value.
- Additional integration tests cover prompt cards, content lessons, teacher classes, wordset games availability and pool filtering, shared flashcard shell rendering, audio credit grid cache batching/stale-lock fallback, image copyright grid privacy/resource guards, import/export/archive boundary checks, media proxy behavior, user progress recommendations, wordset progress reset actions, and more.

## 6) Browser E2E tests (Playwright)

From plugin root:

```bash
tests/bin/run-e2e.sh
```

For automation runs where a 20-minute cap is too tight for the whole serial
suite, use Playwright shards:

```bash
tests/bin/run-e2e.sh --shard=1/8
tests/bin/run-e2e.sh --shard=2/8
tests/bin/run-e2e.sh --shard=3/8
tests/bin/run-e2e.sh --shard=4/8
tests/bin/run-e2e.sh --shard=5/8
tests/bin/run-e2e.sh --shard=6/8
tests/bin/run-e2e.sh --shard=7/8
tests/bin/run-e2e.sh --shard=8/8
```

The June 10, 2026 local runner-health check listed 314 tests at that point, and
the four shards completed with 313 passed and 1 skipped. Later E2E follow-ups
expanded the suite; the July 10, 2026 full discovery listed 390 tests in 90
files, the July 17 discovery listed 436 tests in 95 files, the July 24
discovery listed 453 tests in 95 files, and a July 31, 2026 no-install
discovery lists 479 tests in 97 spec files. The August 6 release audit
exercised 597 tests. The August 21 source-frozen discovery listed 692 tests in
108 files; the final accounting was 691 passing cases and one expected opt-in
performance skip, including focused green reruns for three corrected failures.
The August 26 stability pass discovered 706 tests in the same 108 files; eight
serial shards completed with 705 passed, one expected opt-in performance skip,
and zero failures.
The September 1 maintenance pass discovered 710 tests in the same 108 files;
eight serial shards plus focused reruns accounted for 709 passes, one expected
opt-in performance skip, and zero product failures. The focused reruns resolved
transient Local navigation pressure and corrected browser-harness selectors.
The September 4 reliability pass discovered 726 tests in 114 files. Eight
serial shards plus a corrected-catalog focused rerun accounted for 725 passes,
one expected opt-in performance skip, and zero product failures. One invalid
shard was restarted after the manually started Local FastCGI worker ended and
returned 502; the unchanged shard then passed 62/62.
The September 6 codebase-review remediation (6.7.35) discovered 729 tests in
115 files. Eight serial shards plus one unchanged focused rerun accounted for
728 passes and one expected opt-in performance skip. The rerun resolved a
private-wordset hub readiness timeout while bounded catalog counts were still
building; all access assertions remained intact. The canonical PHP suite passed
2,547 tests with 62,346 assertions and nine expected skips; builder filesystem
checks passed 13/13, with 6,328 canonical gettext keys and eight valid context packs.
The September 11 maintenance follow-up (6.7.39) discovered 849 tests in 122
files. Eight initial serial shards plus focused post-fix runs account for all
848 regular cases; this is coverage across runs, not one final unsharded run.
The opt-in performance case was run separately: Genç completed nine scenarios
before cold recorder-queue completion exceeded its unchanged 120-second budget.
See `MAINTENANCE_BACKLOG.md` for the measured follow-up and performance results.
The complete PHP suite passed 2,657 tests with 65,239 assertions and nine expected
skips. Focused browser checks passed 59 editor cases, 47 startup/maintenance
contracts, 14 performance-runner contracts, and the real WordPress recording
tools scenario. Builder tests passed 13/13; catalogs passed with 6,384 canonical
keys, 800 public keys, and eight valid context packs. Local startup states are
covered by simulation; this pass verified the real already-running-site path
without stopping the user's Local app.
These are dated local discovery snapshots, not fixed suite-size expectations.
Treat a short unsharded timeout as an automation budget problem unless a
shard isolates a hung spec; if the unsharded command still stalls beyond 35
minutes after shards pass, investigate suite-level state leakage or Local-site
slowness.

An earlier Windows Local allocation had one `php-cgi` worker and was observed
recycling it after roughly 500 dynamic requests. The October 19 runtime repair
restored the configured two-worker allocation; verify current worker availability
and request queues rather than assuming one worker. Eight release-validation
shards remain useful for the larger suite. If a large shard catches
one Nginx `502`, confirm simultaneous `WSARecv()` failures in the site's Nginx
error log and a changed worker PID/start time, then rerun the exact failed spec
or request-heavy file on the fresh worker. Keep 5xx assertions strict: do not
add a generic retry, and treat a route that fails again before the recycle
boundary as an application failure.
The separate pre-test `/wp-admin/` warmup has the narrowly bounded readiness
retries described above; measured requests and assertions remain strict.
Its filesystem-only deadline fixtures disable Bash's automatic `SECONDS`
clock before simulating elapsed time, so host scheduling cannot change the
expected retry count or remaining timeout.

Read-only live-site smoke checks use a separate Playwright config and a local-only site list:

```bash
tests/bin/run-live-smoke.sh
```

The desktop example checks the visible wordset menu with
`expected.utilityBarSelector` set to `details.ll-wordset-menu > summary`.
For Turkish Textbook Vocab and Word Boat Nepali, search for `Animals` and set
`interaction.openDuringWordsetSearch` to `true` so the example's `openSelector`
launches Practice from a matching lesson. After closing the quiz, the smoke
checks the explicit no-match state and clears the query. Choose
`exercise.wordsetSearchRestoreSelector` for the original view.

- Turkish Textbook Vocab shows curriculum levels. Use
  `[data-ll-wordset-page][data-ll-level-view="home"] [data-ll-level-card]`.
- Word Boat Nepali shows lessons directly. Keep the example's
  `[data-ll-wordset-main-grid] .ll-wordset-card[data-cat-id]`.

The original visible count must recover. The request audit covers search,
quiz cleanup and restoration.

For the current inventory, run:

```bash
tests/bin/run-e2e.sh --list
```

Representative E2E coverage areas:

- `tests/e2e/helpers/admin.js`
  - Provides the shared admin login, bounded REST fixture calls, temporary page creation, and cleanup helpers used by admin-authenticated browser specs. Admin navigation retries only a bounded run of transient 502/503/504 responses so a Local PHP-CGI recycle does not turn into a misleading 60-second DOM timeout; persistent gateway failures remain hard failures.
- `tests/e2e/specs/admin-helper-contracts.spec.js`
  - Verifies the shared admin navigation helper recovers from one transient gateway response and fails clearly after its bounded retry budget.
- `tests/e2e/specs/admin-maintenance-pages.spec.js`
  - Verifies the WebP optimizer and orphaned-media admin pages load their review controls without unrelated maintenance scans breaking the page.
- `tests/e2e/specs/bulk-category-edit-request-ownership.spec.js`
  - Verifies duplicate bulk-editor opens coalesce and a non-cancelable response for an older post selection cannot replace the current common-category state or hidden add/remove calculation.
- `tests/e2e/specs/image-webp-optimizer-mutations.spec.js`
  - Verifies the WebP optimizer restores a failed card for an explicit retry, settles a successful retry, continues later chunks after a failed bulk batch, and reports the exact partial result without leaving controls busy.
- `tests/e2e/specs/audio-image-matcher-pagination.spec.js`
  - Verifies matcher requests stay serialized, delayed Start/Skip/page actions cannot overlap, image and next-audio failures expose retry, timed-out reads abort cleanly, deterministically released slow assignment writes stay authoritative, failed assignments restore the current choice, native image buttons work once via Enter or Space, and rematches refresh both old/new used states.
- `tests/e2e/specs/audio-recorder-category-switch.spec.js`
  - Verifies the category-neutral recorder overview, all-category native named links with exact cached counts or bounded pending hydration, exact completed counts, dedicated category-page navigation/back state, and focused queue continuation without the removed dropdown/in-place switching path. Overview regressions cover direct jumps to later visible shells, hidden-shell exclusion, untouched-before-pending fairness, partial exhaustion with explicit Retry, whole-JSON deadlines, fail-closed card/classification checks, catalog reload recovery, and focus preservation.
  - Focused reads also enforce JSON-body deadlines, localized native transport/parser errors, buffered prompt/cursor retention, late-body fencing, and explicit retry.
- `tests/e2e/specs/audio-recorder-reduced-motion.spec.js`
  - Verifies recorder spinners, decorative shells, progress animation, category-card hover/focus movement, and interactive transitions are disabled when the browser requests reduced motion.
- `tests/e2e/specs/wordset-buttons-loading-refresh.spec.js`
  - Verifies the wordset-button shell serially retries bounded refreshes, preserves shortcode attributes, honors durable server backoff without exhausting its failure budget, refreshes expired nonces, discovers late page-builder shells, and never overlaps requests. Manifest-backed navigation keeps its image cards, links, retained order/focus, and stable geometry usable while only count pills hydrate, then reconciles keyed cards in place by removing ineligible cards and appending newly eligible cards; the next page render may use the newly published exact ranking. A genuinely cold no-manifest response retains the fixed skeleton. Terminal failures expose the translated, theme-resistant manual Retry state without discarding the usable last-exact navigation.
- `tests/e2e/specs/image-aspect-normalizer-worklist-pagination.spec.js`
  - Verifies Image Aspect Normalizer worklist status refresh advances only through explicit bounded pages.
- `tests/e2e/specs/admin-import-preview-undo.spec.js`
  - Verifies the admin import UI can preview a server-side zip bundle, confirm import, and undo the resulting import record.
- `tests/e2e/specs/import-job-recovery.spec.js`
  - Verifies recovery-required snapshots on page load and after a process failure show Reload for readback and never offer Resume or Discard of an uncertain mutation step.
- `tests/e2e/specs/flashcard-gender-support-normalization.spec.js`
  - Verifies category gender-support flags normalize correctly before Gender mode enablement checks.
- `tests/e2e/specs/flashcard-loader-wordset-isolation.spec.js`
  - Verifies stale category AJAX responses cannot overwrite current wordset
    data in the flashcard loader, category preloads are serialized, retryable
    `429` category responses are retried within one elapsed warming deadline,
    persistent warming returns one typed retryable timeout with cleared request
    state so a later manual attempt can succeed, immutable payload pages are drained in
    order with the rendered locale, one stale-cursor restart cannot mix
    generations, and an underfilled bounded Practice category handoff rolls back
    atomically before quiz setup while sparse Self Check and Gender handoffs do
    not inherit Practice's distractor-pool requirement.
- `tests/e2e/specs/flashcard-audio-readiness.spec.js`
  - Verifies target playback waits for usable buffering, a transient media
    `stalled` event does not fail an audio preload that subsequently becomes
    playable, and prompt-audio selection uses helpers loaded after the module.
- `tests/e2e/specs/flashcard-feedback-lifecycle.spec.js`
  - Verifies gesture-started answer feedback, onset-aware transitions, wrong-answer prompt replay after failure, and cancellation fences across replacement and session changes.
- `tests/e2e/specs/flashcard-feedback-recovery-native.spec.js`
  - Uses real MP3/native media failures and decoded waveform evidence to verify the same feedback element recovers on the next answer gesture; this is not a substitute for the user's physical-device listening check.
- `tests/bin/check-feedback-media-ranges.cjs`
  - Read-only explicit-target check: `node tests/bin/check-feedback-media-ranges.cjs --base-url <plugin-directory-url>`. Requires exact raw bytes, correct full/range metadata, and `no-transform` for both versioned feedback MP3s with identity/gzip/Brotli acceptance. At most 16 unauthenticated GETs, no redirects/retries or writes; follow `tests/LIVE_SITE_TESTING.local.md` before choosing a deployed target. `--help` performs no network access.
- `tests/e2e/specs/flashcard-category-catalog-pagination.spec.js`
  - Verifies the standalone category picker fetches later catalog pages only after Load more, sends the continuation offset and wordset scope, preserves checked categories, and hides the control at the end.
- `tests/e2e/specs/quiz-pages-catalog-warmup.spec.js`
  - Verifies cold quiz catalogs continue through bounded asynchronous batches, can progress beyond twelve batches, and convert a stalled request into translated Retry state whose replacement generation fences the stale response.
- `tests/e2e/specs/flashcard-image-translation-option-render.spec.js`
  - Verifies image answer options with translation captions keep full image tile sizing, adapt caption rows, hide empty captions cleanly, and stay inside small embedded iframe viewports without shrinking large iframe/desktop cards; white prompt images retain a visible shadow boundary on mobile and desktop.
  - Covers shared full-screen phone controls and spacing across answer types in nested and portaled quizzes. Checks that the title stays in place during loading and that full-size picture tiles admit a third row when it fits.
- `tests/e2e/specs/flashcard-study-prefs-save.spec.js`
  - Verifies rapid Practice preference saves preserve the latest queued state and recover from explicit pre-write lock contention after the quiz closes.
- `tests/e2e/specs/wordset-study-save-recovery.spec.js`
  - Verifies serialized goal/state writes and bounded typed lock-refusal retry. Failed optimistic state saves retain choices with visible localized Retry and dirty-navigation protection; older acknowledgements cannot overwrite an edit during debounce, and feedback remains visible/theme-resistant on a scrolled page.
- `tests/e2e/specs/prompt-card-progress-tracker.spec.js`
  - Verifies prompt-card and normal learner events keep exact UUIDs across partial failure, timeout, overlapping activity, reload, and user/wordset journal transitions. Typed progress-sync 429/503 responses must honor the longer JSON/header `Retry-After` value as one persisted cooldown across authenticated and offline reloads: sustained new activity remains journaled without repeat POSTs or postponing the deadline, the exact ordered batch resumes automatically, partial success preserves newer-activity timers, and full success clears both the queue and cooldown.
  - Exercises the offline queue at 2,500 and 2,501 events. The test verifies unchanged UUID retention, capacity during an active batch, a truncation warning that survives reload, and storage-write failure and recovery.
  - Verifies guest activity reports send only the action and nonce after a valid round, retry once with a refreshed nonce, and suppress repeat reports after success.
- `tests/e2e/specs/flashcard-widget-start-flow.spec.js`
  - Verifies standalone `[flashcard_widget]` start flow reaches the quiz popup.
- `tests/e2e/specs/page-speed-throttled-load.spec.js`
  - Verifies the learn page still becomes usable within a configurable budget while Chromium throttles localhost traffic to a slower network profile.
- `tests/e2e/specs/wordset-page-speed-large-wordset.spec.js`
  - Verifies a large wordset page such as `/genc-palu/` reaches visible category cards within a configurable throttled-load budget.
- `tests/e2e/specs/performance-benchmark.spec.js`
  - Opt-in benchmark for static `ll-perf-small`, `ll-perf-medium`, and `ll-perf-large` fixtures. It records medians for seeded learn-grid, wordset, progress, games, search, and quiz-popup scenarios, then compares them with the previous matching JSONL history record.
- `tests/e2e/specs/wordset-manager-settings-ui.spec.js`
  - Verifies frontend wordset-manager tools stay usable under narrow/mobile layouts, including the Wordset Editor table and full-width recording details. Recorder-queue coverage also checks selected-recorder switching, neutral identity-free active-batch shimmer shells plus hidden identity markers, a smaller first request followed by automatic resource-safe serial batches while the end sentinel remains visible, pause/resume behavior, untouched-before-pending retry fairness, resolved-empty category removal, error-only Retry recovery, incomplete/unclassified response failure states, and the absence of normal Load more/loaded-count UI or misleading numbered overview pages.
- `tests/e2e/specs/gender-mode-adaptive.spec.js`
  - Verifies adaptive Gender mode rules: "I don't know" behaves as wrong with 2-correct recovery, Level 1 requires 3 correct answers and learn-like intro pacing, and dashboard results always expose next-activity + next-set actions with chunk-scoped categories. Bounded logical sessions retain exact-once ownership when newer browser progress re-buckets stale server levels, checkpoint after Level 1 groups without emitting an intermediate mode completion, automatically continue Level 2/3 groups without resetting logical progress, and emit completion exactly once at final results.
- `tests/e2e/specs/listening-sequence-weighting.spec.js`
  - Verifies Listening mode sequence weighting and replay behavior stay within expected constraints, while large category selections advance through a bounded prefetch window and invalidate old-session requests.
- `tests/e2e/specs/practice-audio-resume.spec.js`
  - Checks native recording playback across a frozen tab, an interrupted or detached button analyser, and browsers without media-element capture.
- `tests/e2e/specs/listening-visualizer-regression.spec.js`
  - Verifies Listening visualizer warmup/resume behavior and countdown-hide recovery.
- `tests/e2e/specs/offline-app-shell-launcher.spec.js`
  - Verifies the offline app launcher filters/sorts/selects categories, launches the real shell wiring, exercises the sync panel sign-in/login-failure/manual-sync/sync-failure/disconnect flow against a fake progress tracker, and applies remote sync snapshots to selected categories, progress sorting, next recommendations, and synced study preferences.
  - Checks translated timeout and failure feedback and the separate queue capacity, truncation and storage warnings.
- `tests/e2e/specs/wordset-offline-export-job-progress.spec.js`
  - Verifies offline-export jobs advance through resumable continuation batches, expose a labelled progress indicator, abort and fence a stalled continuation, preserve the durable token, and resume only after an explicit user action; job creation is deliberately not auto-retried after an ambiguous response.
  - An interrupted append checkpoint instead ends that export, hides Resume/download, and enables starting a new export. `OfflineAppExportTest` covers server lock/checkpoint/expiry behavior; the builder's separate `npm test` covers staged replacement and rollback preservation.
- `tests/e2e/specs/offline-app-sync-error-wp.spec.js`
  - Seeds a real WordPress offline-app bundle, signs in through `ll_tools_offline_app_login`, forces one WordPress `ll_tools_offline_app_sync` conflict response, and verifies local pending progress, sane connected state, and manual retry through the real sync handler. This closes the former WordPress-backed sync error-fixture gap; only genuinely new server conflict semantics need new cases.
- `tests/e2e/specs/google-classroom-admin-ui.spec.js`
  - Uses a local WordPress-backed fixture to verify safe unconfigured and locally mocked connected states, configuration-only secrets, bounded active-course presentation, write controls remaining unavailable, same-origin Disconnect success/empty-state transitions, redacted failures, and zero browser requests to Google provider hosts. It is not live OAuth or grade-passback proof.
- `tests/e2e/specs/practice-option-constraints.spec.js`
  - Verifies Practice mode answer option counts/constraints across category setups, that failed round-local image distractors can be excluded while a healthy reserve is selected from the expanded hydrated pool, and that option preloads skip prompt-only distractor media while retaining audio/image media required by the answer type.
- `tests/e2e/specs/quiz-launch-config.spec.js`
  - Verifies selected card category/mode/wordset are forwarded into widget state.
- `tests/e2e/specs/quiz-popup-text-translation-options.spec.js`
  - Removes the target category from the initial localized registry to model a later catalog page, then verifies the launch trigger synthesizes the correct audio/text-translation configuration, AJAX request, and rendered answers.
- `tests/e2e/specs/text-to-text-learning-intro.spec.js`
  - Removes the target category from the initial localized registry, then verifies a learning launch preserves its text-translation prompt and text-title option through the AJAX request, synthesized category config, and introduction pair cards.
- `tests/e2e/specs/quiz-mode-transitions.spec.js`
  - Opens `/learn/`, starts the first quiz card, verifies the floating mode control is absent, and exercises Self Check, Listening, Practice, and supported Learning transitions through the existing results actions.
- `tests/e2e/specs/quiz-popup-fallback-modal.spec.js`
  - Verifies quiz launch falls back to the iframe modal shell when the inline flashcard launcher is absent, including timeout/retry/embed-ready behavior and translated load-error/direct-open recovery.
- `tests/e2e/specs/quiz-popup-open-close.spec.js`
  - Verifies quiz popup open/close behavior, page-state cleanup, background selection blocking, and guarded Backspace/browser-back close behavior.
- `tests/e2e/specs/quiz-iframe-recovery.spec.js`
  - Verifies shared and standalone quiz dialogs trap focus, isolate background content, restore the opener, expose timeout/load-error recovery, wait for and accept late embed-ready signals, and honor reduced-motion preferences.
  - Checks that a portaled phone quiz keeps full-size answer cards, shared phone header sizing, and a 44 px repeat-button target when launched from a compact container.
- `tests/e2e/specs/quiz-results-repeat-restart.spec.js`
  - Verifies the results-page Repeat action starts a fresh practice round instead of leaving the loader stuck, bounded In Progress/Starred continuation plus subsequent rounds replace stale or generic header copy with the concrete target category while retaining session-level filter metadata, and a failed continuation renders one localized retry state without the false no-content line before cleaning that state up immediately on Retry. Mode switches generation-fence queued and already-in-flight bounded continuations, and stale fulfillment/rejection cannot append, show an error, erase the replacement single-flight guard, or block the new mode. It also verifies unready rendered images are not shown, failed distractor images can be pruned only when a healthy two-option round remains, an underfilled rendered round refills once from the hydrated reserve without resetting long-session progress, and playable mounted prompt audio remains authoritative before and after image retries without another background probe.
- `tests/e2e/specs/quiz-results-mobile-layout.spec.js`
  - Verifies mobile results remain below the close control and inside the viewport, and that the recoverable continuation error card keeps its neutral Retry geometry, colors, focus treatment, and 44px target under later hostile theme CSS while hiding the in-round progress bar. Floating mode controls are absent from all quiz shells; mode choices remain available through launch and results actions.
- `tests/e2e/specs/self-check-shared-image-grouping.spec.js`
  - Verifies Self-check groups words that share one image into a single review
    card while preserving per-word answer audio, and that client-side bounded
    image-hash comparisons block similar options while preserving explicit
    similarity overrides and unconditional exact-image blocking. Bounded chunks
    append into one cumulative logical session, and an overlapping image group
    cannot score an already answered word twice.
- `tests/e2e/specs/wordset-page-category-search.spec.js`
  - Verifies main wordset category search uses the durable tokenized async word/translation lookup while keeping provisional local/category-shell matches visible and usable throughout the 120-second bounded preparation retry. An invalid or missing search token triggers a pathname-only background refresh and one replay of the active query. If recovery fails, the explicit Retry control uses a one-shot reload whose marker is stripped after the fresh page loads. The spec also covers stopping irrelevant warming when a visible result navigates, pausing it while a result quiz owns the popup loader, and retaining hidden-selection cleanup, add-category hiding, clear-button behavior, and diacritic-insensitive matching. Staff pending-transcription visibility remains covered at the PHP privacy/query layer.
- `tests/e2e/specs/wordset-page-lazy-loading.spec.js`
  - Verifies lazy wordset-page card hydration from ID-only category shells and sparse registry defaults, deferred preview shells, unloaded category/content search hydration with bounded request chunks, inactive-category card actions including durable pending-to-complete deletion, and mixed content lesson order with category-only selection behavior.
- `tests/e2e/specs/private-wordset-access-wp.spec.js`
  - Seeds a private wordset with enough categories to require lazy hydration, proves the assigned manager receives the route, complete bounded card set, and hydrated card navigation, and proves an unassigned user plus an anonymous visitor receive direct 404 responses without issuing the private lazy-card request.
  - Setup settles pending lesson/quiz invalidations before preparing the exact fixture-manager count scope with the normal bounded worker, capped at 128 batches and 120 seconds. It requires the expected exact lesson count, ready card and current generation before returning, then restores the caller's user. The separate `inspect-hub-counts` command verifies the marked fixture/version from a fresh process without finalizing mutations or advancing count work; a seed-process cache hit alone cannot prove next-request readiness. Browser assertions and budgets stay unchanged; cold-manifest behavior remains covered by `WordsetButtonsShortcodeTest`. `private-wordset-fixture-counts.spec.js` checks setup, shutdown-generation stability and nonadvancing inspection with PHP mocks and needs neither Local nor Chromium.
- `tests/e2e/specs/wordset-page-progress-loading.spec.js`
  - Verifies initial Progress analytics uses accessible graph and table skeleton previews until success, confirmed-empty, or error settlement, including reduced-motion behavior and no premature empty copy. It also verifies the 2,714-ID Zazaca filtered snapshot is reused without a duplicate ID request, transported in one scalar request field, replanned into bounded server chunks, hydrates only the first candidate chunk at launch, and retains the full logical session identity for serial Practice continuation. A 2,184-word cold-launch regression holds exact-ID acquisition, planning, and initial hydration beyond the configured base deadline and requires the large-selection adaptive deadline to preserve one uninterrupted Practice commit; later chunks and ordinary small selections retain the base timeout and Retry contract. A separate 1,505-ID regression requires Listen, Gender, and Self Check to use that same bounded first-chunk startup; Listen and Self Check append verified chunks into uninterrupted sessions, while Gender carries homogeneous level metadata, pauses after Level 1, and permits automatic Level 2/3 continuation. Learning also proves first-chunk-only startup with explicit results-stage continuation. The popup and loader must appear in the original click turn, stage markers cover IDs/plan/hydration/commit, cached IDs invalidate on progress changes, active ID/plan/hydration requests really abort on selected-row Close/Escape, and same-mode replacements or immediate retries produce one non-overlapping launch. The same surface disables conflicting controls while active, rejects stale scope after a filter change, holds its inline loading state through flashcard commit, and exposes one inline Retry path after acquisition, planning, or hydration failure.
- `tests/e2e/specs/wordset-hidden-categories.spec.js`
  - Uses mocked pages and saves to verify Hidden Categories cards stay in place and reversible after unhiding, failed saves preserve the current state, and the lesson and its return link reflect the saved category preference. Checks mobile overflow without a WordPress server.
- `tests/e2e/specs/site-tools-frontend.spec.js`
  - Verifies the frontend `[ll_site_tools]` workspace exposes admin setting forms, recording-type controls, managed-page controls, and maintenance action wiring, including the cache-flush form target and mobile overflow check.
  - Opens the administrator's Activity Report on the same page, checks private/no-store response headers and the Learner Progress link, and returns to Site Tools.
- `tests/e2e/specs/site-sync-admin-orchestration.spec.js`
  - Verifies the Site Sync admin retries a failed overview, applies remote updates in sequential batches, keeps a stalled batch single-flight, and restores an explicit retryable state when that pending batch settles as a failure.
- `tests/e2e/specs/audio-recorder-prompt-card-fixture.spec.js`
  - Verifies a local WordPress-backed prompt-card fixture is exposed through `[audio_recording_interface]` as a prompt-audio queue item with the expected wordset, category, and prompt-card payload.
- `tests/e2e/specs/word-audio-theme-resilience.spec.js`
  - Verifies `[word_audio]` remains a compact 1.5rem square under later-loading Astra/Elementor-style global button rules, including hover and keyboard-focus states.
- `tests/e2e/specs/word-audio-bulk-recording-type-edit.spec.js`
  - Verifies WordPress bulk edit loads only the selected recordings, coalesces duplicate opens, fences out-of-order responses after the selected rows change, enables replacement only for a uniform recording-type set, serializes an explicit changed replacement, and keeps ambiguous or failed loads non-mutating. PHP integration coverage owns capability filtering and the final taxonomy replacement/clear behavior.
- `tests/e2e/specs/audio-recorder-prompt-card-upload.spec.js`
  - Verifies a limited `audio_recorder` user can upload prompt-card prompt audio through the real WordPress AJAX handler, stores the prompt-audio attachment, and cannot upload to an inaccessible prompt card.
- `tests/e2e/specs/audio-processor-queue-pagination.spec.js`
  - Verifies Audio Processor tabs load bounded queue pages lazily through returned keyset cursors, preserve page-local selection and tab-specific cursor state, restore a processed recording's return page, and choose the first non-empty work tab when the default queue is empty.
- `tests/e2e/specs/audio-processor-waveform-resize.spec.js`
  - Checks the queue and review at phone widths and after rotation, including long words and recording types, open word editors, waveform alignment, touch trimming and interrupted gestures. Queue editing remains available on browsers without Web Audio.
- `tests/e2e/specs/audio-processor-delete-all.spec.js`
  - Verifies bulk review deletion caps concurrency, keeps only failed recordings selected for Retry, applies request deadlines, publishes accessible busy/status state, shares one deletion mutex with individual deletion and in-flight audio processing, and removes completed cards immediately when reduced motion is requested.
- `tests/e2e/specs/audio-upload-speaker-search.spec.js`
  - Verifies bulk audio upload searches a bounded manager-visible speaker endpoint and exposes selected, empty, and request-error states without preloading every account. Shared audio/image controller parity covers scope, category visibility, preview text, and prompt/option fallbacks so disabled choices cannot remain selected.
- `tests/e2e/specs/content-lesson-route-media.spec.js`
  - Verifies a local WordPress-backed content lesson route plays a real uploaded WAV with range support and finite duration, seeks from a transcript cue, and renders notes plus its related vocab lesson link. The same fixture verifies a corpus collection page and reader, public content-index pagination/accessibility, ranked numeric order/translations/pagination, and a retained-shadow permanent redirect.
- `tests/e2e/specs/content-lesson-progress.spec.js`
  - Verifies completion autosave sends one canonical request, exposes saving/saved accessible state, updates the completion control only after success, preserves the prior state when saving fails, localizes transport/parser errors, and turns a timeout into explicit Retry while fencing the stale attempt.
- `tests/e2e/specs/teacher-classes-frontend.spec.js`
  - Verifies frontend teacher-class workflows including teacher-role create/delete, selected-class redirects, signup invite registration, admin assignment of an existing learner, Practice score/date and 30-day-attempt rendering, dynamic-column progress sorting with ascending re-toggle, unavailable-row stable-tail behavior in either direction, `aria-sort` and retained focus, learner removal, and legacy wp-admin class/account search/redirect-state preservation.
- `tests/e2e/specs/teacher-sort-focus-visible.spec.js`
  - Verifies sortable teacher headers retain an explicit keyboard-visible focus indicator under hostile theme styles.
- `tests/e2e/specs/text-document-review-notes-autosave.spec.js`
  - Verifies one-flight/latest-queued autosave, saved-value CAS bases, server-normalization reconciliation without a save loop, timeout/late-response fencing, and visible same-key conflicts without automatic overwrite.
- `tests/e2e/specs/transcription-manager-ipa-keyboard.spec.js`
  - Verifies sticky IPA keyboard layout and symbol insertion without an immediate save, then requires one draft save before the illegal-symbol result refresh and preserves the edited IPA in the refreshed row.
- `tests/e2e/specs/transcription-manager-review-filter-regression.spec.js`
  - Verifies marking a transcription as reviewed updates the row in place without refreshing the filtered result list out from under the current admin session; review responses preserve text/IPA typed after the request began; duplicate word-note editors serialize latest-value-wins autosaves; and dirty rows display the detached editor loading shell immediately, save once before fetching, advance their saved baseline cleanly, and release a timed-out prepared shell without aborting or duplicating the ambiguous save.
  - Search and view-transition races hold text/IPA, review, and internal-note
    saves, then prove newer drafts survive until saved or explicit retry.
    Reversed and timed-out search responses cannot replace current results;
    delayed symbol, letter-map, and orthography callbacks remain in their view.
- `tests/e2e/specs/vocab-lesson-bulk-editor-mobile.spec.js`
  - Verifies vocab lesson bulk editor controls stay within viewport on mobile layouts.
- `tests/e2e/specs/vocab-lesson-word-editor-mobile.spec.js`
  - Verifies the vocab lesson word editor keeps its save/cancel footer visible while the form body scrolls on mobile layouts.
- `tests/e2e/specs/vocab-lesson-deferred-grid.spec.js`
  - Verifies ordinary deferred lesson shells expose image-sized shimmer cards before hydration, enforce the AJAX timeout, hydrate legacy grids, and serially append prepared large-lesson pages without overlapping requests. Staff cards open the detached word editor only after word or recording edit actions, and hidden feedback stays hidden under theme overrides. PHP integration coverage verifies bounded public/staff order preparation, signed cursor pages, manual order, staff draft/hidden-card preservation, page boundaries, lightweight admin cards, and the initial large-count DOM ceiling.
  - Preparation also has overall/no-progress bounds, pending-read cancellation and late-response fences, explicit fresh replacement after repeated invalid cursors, and copied-card/focus retention.
- `tests/e2e/specs/vocab-lesson-category-settings-panel.spec.js`
  - Verifies category settings keep one mutation in flight, replay only the latest queued edit after ordinary completion, recover visibly from failures/timeouts, and use the target-category server revision fence so a stale late request cannot overwrite a newer direct target save. Line-Up sequence/candidate read failures stay independent with bounded deadlines and per-view Retry. Source-only changes to inherited isolated-category Line-Up settings are outside that single-term fence and remain tracked as a dependency-revision/materialization follow-up in `MAINTENANCE_BACKLOG.md`.
- `tests/e2e/specs/vocab-lesson-word-options-mobile-layout.spec.js`
  - Verifies theme-resistant mobile/sticky layouts and failed-scope retention: a pending groups request may fail while newer pairs save, but Saved remains unavailable until explicit groups Retry succeeds; unsaved work retains a navigation warning.
- `tests/e2e/specs/dictionary-shortcode-deferred-toolbar.spec.js`
  - Verifies deferred toolbar/filter/search/detail behavior plus localized Retry after rejected or malformed reads, bounded header/body deadlines, warming exhaustion, and stale-query fencing. Letter browsing keeps its selected source filters.
- `tests/e2e/specs/vocab-lesson-title-request-timeout.spec.js`
  - Verifies category-title mutation deadlines restore the editor with translated error state and require an explicit retry instead of automatically duplicating an ambiguous write.
- `tests/e2e/specs/vocab-lesson-word-options-modal.spec.js`
  - Verifies the Word Options iframe modal traps focus, isolates/restores page state, requires the same-origin editor readiness marker, exposes translated deadline, Retry, and direct-open recovery instead of spinning forever, and disables decorative close/loading animation under reduced motion.
- `tests/e2e/specs/vocab-lesson-prereq-editor.spec.js`
  - Verifies lesson-page prerequisite editing supports search, multi-select, deselect, and stable saved-state feedback on desktop and mobile layouts.
- `tests/e2e/specs/maintenance-doc-contracts.spec.js`
  - Verifies source/docs contracts that are cheap to check in the Playwright runner, including registered public shortcodes being documented in `README.md`, `CODEBASE_ARCHITECTURE.md` matching direct bootstrap include order, high-confidence hardcoded UI-string contexts using WordPress i18n wrappers, wordset-games public JS avoiding duplicated English `i18n` fallback strings, and Turkish PO high-risk glossary/tone checks.
- `tests/e2e/specs/frontend-recovery-localization-wiring.spec.js`
  - Verifies new frontend timeout/retry/status copy is wired through WordPress localization and every audio fallback key has a server-side gettext source.
- Known E2E coverage gaps still worth adding after the self-contained admin mutation coverage above:
  - Prompt-card recorder remaining gaps are real browser microphone permission permutations and future data-contract changes. The local WordPress-backed queue fixture, limited-recorder real upload regression, self-contained prompt-card upload/advance regression, prompt-card quiz payload coverage, and lesson-grid browser coverage are already represented.
  - Real browser permission-prompt permutations and live hosted API behavior under real credentials/latency beyond the mocked Speaking Practice microphone-denial, record/transcribe/score, and hosted transcribe/score failure flows.
  - Offline app service-worker/install behavior if a browser PWA/service-worker runtime is added, plus broader hosted/offline deployment permutations beyond the local WordPress-backed conflict retry fixture.
  - Site Sync behavior against a controlled remote staging peer under real latency and ambiguous connection loss. The local mocked browser contract deliberately proves single-flight/failure settlement without claiming an automatic retry or idempotency protocol that the product does not expose.
  - WebP encoder/filesystem integration on each supported server image stack. The browser contract proves mutation, retry, partial-failure, and busy-state orchestration without treating a mocked response as proof that GD/Imagick can encode and replace a particular live upload.
- `tests/e2e/specs/wordset-pages-listening-launch.spec.js`
  - Verifies wordset page launch actions can open Listening mode with the
    expected category/wordset context, avoid the signed-in dashboard bulk-word
    fetch, preserve popup loading while category materializations warm, and use
    the paged payload envelope for no-candidate category hydration. A launch
    that exhausts the bounded warming deadline must clear the global loader and
    dialog busy state, retain the popup with a translated Retry action, and let
    that manual retry initialize the same Listening selection. Broad and
    progress-filtered logged-in selections, signed-in explicit categories, and
    full-scope signed-in fallbacks use one bounded launch-plan request
    that either preserves every match across server-planned transport chunks or
    fails closed for an impossible sparse layout. They serially hydrate only the
    current chunk, then append the next verified chunk before results so the
    learner sees one logical Practice, Listen, or Self Check session with a full progress denominator
    and no intermediate Continue/Next Set action. Bounded Learning keeps
    presentation- and aspect-compatible 8-15-word chunks within eight categories,
    prefers no more than 12 words in large scopes while retaining 13-15 only
    when splitting would create an invalid tail,
    tracks exact targets separately from compatible fillers without a full-category
    fallback, and advances later chunks through the results-screen Next action.
    Gender owns homogeneous starting-level chunks exactly once, caps Level 1 at
    10 and Levels 2/3 at 15, checkpoints Level 1 at results, and automatically
    advances Level 2/3; a newer browser level may re-bucket a stale server hint
    without dropping the word. Direct specific-wrong-answer-only
    rows remain available as options without entering the target plan, while a
    prompt card's canonical answer remains targetable for generic modes, while
    Gender requires direct published-target provenance. Category queues are
    kept contiguous and owned queues are ordered largest-first. Runnable chunks
    then sort by fewest categories, fullest word count, and stable original order
    so the opening card needs the fewest serial category requests,
    and the selected progress filter remains visible across hydration boundaries. Verified candidate rows are handed
    directly to the flashcard runtime without a second AJAX fetch for the same
    chunk. Aggregate score/replay state survives each automatic-session boundary;
    results plus mode-session completion occur once after the final chunk of a
    Practice, Listen, Self Check, or full bounded Gender selection. Learning's deliberately
    separate results-stage sets retain one completion per pedagogical set. Selection-plan,
    ordinary hydration, and continuation requests all enforce the configured
    deadline. A typed 503 or other transient transport failure retries only the
    failed serial category request without duplicating or advancing the chunk.
    An exhausted ordinary batch closes its loader and reports the error, while a
    failed continuation keeps the same index retryable; a simulated 429 must close every loading
    surface, issue no category requests, and show one retryable error. This is
    also the canonical cross-surface launch-ownership guard: direct-category,
    top-recommendation, next-activity, selection, results Repeat/Continue, and
    bounded-continuation launches abort stale requests, stop warming retries,
    settle pending guards, and prevent older launches from changing UI or
    session state.
- `tests/e2e/specs/wordset-games-space-shooter.spec.js`
  - Verifies the wordset games page bootstraps availability correctly, covers Line Up startup/retry/reorder/completion and Unscramble startup/keyboard tile reorder/completion, checks Word Stack layout/fall-speed regressions, verifies Speaking Practice's mocked mic record -> transcribe -> score path, microphone-denied retry state, and hosted transcribe/score failure retry states, and verifies Space Shooter/Bubble Pop runtime behavior and progress events.
- `tests/e2e/specs/picture-parts.spec.js`
  - Uses the rendered Games shell to verify keyboard selection and audio in Learn, then scaled touch targets, retry feedback, and replay in Practice.
- Additional specs in the same folder cover audio-recorder new-word flows, quiz audio gating, mobile/layout regressions, text fitting, wordset progress/loading shells, and more. Treat this section as a representative summary rather than a full inventory.

For the WordPress browser tests, check the target site before starting the run.

- Point `LL_E2E_LEARN_PATH` at a page whose first quiz supports recorded prompts, Listen and Self Check for `quiz-audio-sound-gate.spec.js` and `quiz-mode-transitions.spec.js`. Include a published isolation recording with reviewed text or IPA of one to three words. The text-only performance fixtures cover different paths.
- For `lti-accounts.spec.js`, use an HTTPS base URL for the secure launch cookie. Configure the same local `LL_TOOLS_LMS_CREDENTIAL_KEY` for WP-CLI and the web server as described in [Moodle setup](../docs/MOODLE_SETUP.md). Use a disposable test key and keep it out of version control.
- The private course and teacher fixtures use `/<slug>/` and `/<slug>/classes/` as canonical URLs. The private course fixture also exercises authorized redirects from legacy `/wordsets/<slug>/` bookmarks, including a lesson URL.

Optional env vars (set directly or in `tests/.env`):

```bash
LL_E2E_BASE_URL=https://starter-english-local.local
LL_E2E_LEARN_PATH=/learn/
LL_E2E_STANDALONE_PATH=/english/
LL_E2E_ADMIN_USER=codex
LL_E2E_ADMIN_PASS=your-temp-local-password
LL_E2E_PAGE_SPEED_PATH=/learn/
LL_E2E_PAGE_SPEED_SELECTOR=.ll-quiz-page-trigger
LL_E2E_PAGE_SPEED_LATENCY_MS=150
LL_E2E_PAGE_SPEED_DOWNLOAD_KBPS=1600
LL_E2E_PAGE_SPEED_UPLOAD_KBPS=750
LL_E2E_PAGE_SPEED_CPU_SLOWDOWN_RATE=1
LL_E2E_PAGE_SPEED_MAX_DOMCONTENTLOADED_MS=7000
LL_E2E_PAGE_SPEED_MAX_ACTIONABLE_MS=10000
LL_E2E_PAGE_SPEED_MAX_LOAD_MS=15000
LL_E2E_PAGE_SPEED_WARMUP_SETTLE_MS=10000
LL_E2E_PERF_RUNS=3
LL_E2E_PERF_HISTORY_FILE=tests/performance/history/performance-history.jsonl
```

Live smoke runner config:

- Create a local JSON file at `tests/e2e/live-smoke/sites.local.json` by copying `tests/e2e/live-smoke/sites.example.json`.
- Or point `LL_LIVE_SITES_FILE` at another local JSON file.
- `tests/bin/run-live-smoke.sh` is serial and intended for anonymous, low-impact public-page checks only.
- Before search transitions, popup launch and popup close, the smoke waits up to 15 seconds for same-origin images to settle, including a short idle window. This lets lazy-loaded previews and quiz images finish before the smoke removes their cards. Failed requests still fail the network audit.
- Before the final image wait, the popup must show its header and a flashcard or self-check round with the loading overlay cleared. The readiness deadline defaults to 30 seconds and is configurable with `interaction.popupReadyTimeoutMs`. Synthetic browser regressions in `specs/live-smoke-readiness.spec.js` make no production requests.
- Each wordset-search query must finish its filtering and durable-search loading state before the next query or clear. Existing provisional cards cannot satisfy the positive-probe check while its request is pending; a deadline or explicit Retry fails the exercise without canceling the request. The real-runtime sequence regression lives in `specs/wordset-page-category-search.spec.js`. Unexpected request aborts remain fatal.
- The runner imports only `LL_LIVE_SITES_FILE`, `LL_LIVE_SMOKE_TIMEOUT_MS`, and `LL_LIVE_SMOKE_PAUSE_MS` from the local test env files; database, browser-login, and other credentials are not passed into the public smoke process.
- Browser request interception blocks service workers and stops unexpected same-origin non-GET requests before dispatch. Blocked attempts are fatal and recorded without request bodies. An allowlisted non-GET is forwarded once and redirects that would replay its method are blocked. Interception disables the browser's HTTP cache. The separate anonymous Cloudflare HTTP cache probes still test the server-side cache.
- Console errors and same-origin request failures, 5xx responses, and unexpected non-GET requests are enforced across both the entry page and any configured navigation target. Default request-failure exceptions are limited to an aborted `POST /cdn-cgi/rum` Cloudflare telemetry beacon and an exact same-origin `GET` media URL that the popup was actively using when the smoke closed it (`net::ERR_ABORTED` in both cases). Both are retained separately in the attached audit summary; unrelated URLs, methods, and failure reasons remain fatal.
- A `503` from the exact `ll_tools_wordset_page_category_search` action is recorded as retryable index preparation only while the configured wordset-search exercise is running. The smoke still fails if that request never recovers to `2xx`, if the UI exposes its Retry state instead of the real no-match marker, or if any other same-origin `5xx` occurs.
- `wordsetButtonMostLessons` waits for every visible wordset link to have a numeric lesson count, including zero. Links with a loading state must reach `ready`. It clicks the highest-count link once and gives that navigation the full configured timeout (30 seconds by default) to reach `DOMContentLoaded`. The strict request audit covers the original navigation.
- During the configured popup exercise, an exact `429` JSON response from `ll_get_flashcard_payload_page` is recorded as expected warming only when its code is `cache_warming`, the same payload request later reaches `2xx`, and the popup exercise completes. Other `429` responses and unrecovered warming remain fatal.
- Keep live-site entries read-only. If opening the quiz UI triggers same-origin `POST` traffic or throws client errors on a public site, omit that entry's `interaction` block and limit coverage to shell assertions plus optional search exercises.
- If a homepage is only a wordset-button hub, add `"navigation": { "type": "wordsetButtonMostLessons" }` so the smoke run clicks the visible button with the highest lesson count before applying the normal wordset-page assertions.
- For `POST /wp-admin/admin-ajax.php`, allowlisted public reads require one URL-encoded form action and no action in the URL query. The defaults are `action=ll_get_words_by_category`, `action=ll_get_flashcard_payload_page`, `action=ll_tools_wordset_page_lazy_cards`, `action=ll_tools_wordset_page_category_search`, `action=ll_tools_wordset_buttons_status`, and `action=ll_tools_get_vocab_lesson_grid`. The runner also allows infrastructure telemetry at `POST /cdn-cgi/rum`. Use `network.allowedAdminAjaxActions` for additional read-only form actions or `network.allowedSameOriginNonGetPaths` for additional exact paths. An exact-path exception applies to every method, so use it only when every accepted non-GET method is safe for the smoke run.
- To verify a Cloudflare page rule/cache rule without changing the normal browser smoke flow, add an optional `cloudflareCache` array to a site entry. Each item can set `url`, anonymous request `headers`, `warmupRequests`, `expectServerIncludes`, and `expectCacheStatus`/`expectCacheStatuses`. For Zazacaogren, the useful pair is one default-language `/sozluk/` check expecting `HIT` and one Turkish `Accept-Language` check expecting `DYNAMIC`.

You can keep machine-local overrides (especially admin creds) in `tests/.env.local` (gitignored).

Tip: prefer the canonical Local HTTPS origin in `tests/.env`; WordPress redirects may not preserve an internal backend port. If no base URL is configured, `run-e2e.sh` derives that canonical origin from `local-site.json` after matching the active Local runtime for this site.

Run one E2E spec with either path style:

```bash
tests/bin/run-e2e.sh tests/e2e/specs/wordset-pages-listening-launch.spec.js
tests/bin/run-e2e.sh specs/wordset-pages-listening-launch.spec.js
```

Network-throttled page-speed regression:

- The throttled spec uses Chromium DevTools network emulation, so it can slow down `localhost`/Local-site requests even when the site is running on your machine.
- Default target:
  - `LL_E2E_PAGE_SPEED_PATH` or `LL_E2E_LEARN_PATH`
  - waits for `LL_E2E_PAGE_SPEED_SELECTOR` (defaults to `.ll-quiz-page-trigger`)
- Default throttle profile:
  - 150 ms latency
  - 1600 kbps download
  - 750 kbps upload
  - optional CPU slowdown via `LL_E2E_PAGE_SPEED_CPU_SLOWDOWN_RATE`
- Default budgets:
  - DOMContentLoaded: 7000 ms
  - first actionable control visible: 10000 ms
  - full load event: 15000 ms
- Before measurement, the spec requires two successful sequential unthrottled target-page warmups, then waits for a configurable settle window (`LL_E2E_PAGE_SPEED_WARMUP_SETTLE_MS`, default 10000 ms). Local can start non-blocking WP-Cron work after a warmup returns, so this window lets the final bounded background batch release the available PHP workers and drain queued requests before the cold-browser, cache-disabled throttled navigation. The performance budgets remain unchanged.
- Run it directly:

```bash
tests/bin/run-e2e.sh specs/page-speed-throttled-load.spec.js
```

- If it fails on a slower machine, inspect the attached `page-speed-metrics` artifact in the Playwright report, then adjust the `LL_E2E_PAGE_SPEED_*` env vars rather than hardcoding machine-specific values into the spec.
- The large-wordset companion spec defaults to `/genc-palu/`, waits for real category cards via `.ll-wordset-card[data-cat-id]:not(.ll-wordset-card--lazy-placeholder):not([data-ll-wordset-inline-placeholder])`, and uses `LL_E2E_WORDSET_PAGE_SPEED_*` env vars:

```bash
tests/bin/run-e2e.sh specs/wordset-page-speed-large-wordset.spec.js
```

To use the default seeded course, set `LL_E2E_WORDSET_PAGE_SPEED_PATH=/ll-perf-large/`.
The runner keeps browser paths literal under Git Bash and forwards the wordset
speed settings to Windows Node under WSL. Keep filesystem paths for fixture
manifests and reports separate from these URL paths.

Seeded performance benchmark:

- Use this when you want release-to-release performance history rather than a single fixed-budget page-speed check.
- The default-profile fixture is defined in `tests/performance/fixtures/performance-wordsets.json`; keep the wordset/category/word counts static and bump `fixtureVersion` when that file changes.
- The seeder reuses the existing fixture when the manifest version, checksum, expected counts, fixture tags, and key pages still match.
- The runner writes one JSONL record with plugin version, git commit, fixture version, throttle profile, medians, p95s, and comparison results. Historical regression gates require clean three-or-more-run records with matching run counts and exact scenario fingerprints; changed or legacy-v2 scenario contracts are labeled `NEW BASELINE`. Dirty runs still produce reports but are not appended to history.
- Named profiles (`xl`, `genc`, and `stress-2x`) authoritatively select their matching manifest, history, and report paths. `LL_PERF_SKIP_SEED=1` only reads and verifies the stored fixture option; it fails before Playwright when the fixture version or canonical checksum differs. The parent passes that small stored JSON to the PHP verifier as an explicit argument because redirected stdin is unreliable across WSL/Windows-PHP boundaries, then locks every exported `LL_E2E_PERF_*` value so child `.env` loading cannot change paths, run counts, history flags, completion limits, or budgets.
- After that read-only stored-option verification, every profile runs a bounded target-wordset category-search readiness preflight. It fails before Playwright on terminal/backoff/stalled/signature-drift state or mismatched row, distinct-word, and distinct-category counts; `LL_PERF_SEED_ONLY=1` includes this preparation. The measured search keeps the normal 20-second interaction budget and reports an unexpected Retry state immediately.
- Progress, settings-hub, and recorder-queue scenarios are authenticated, so keep `LL_E2E_ADMIN_USER` and `LL_E2E_ADMIN_PASS` set in `tests/.env.local`. A recorder-enabled manifest such as Genç fails instead of silently skipping those scenarios when credentials are absent.
- Focused recorder queue regression coverage must exercise limits after eligibility for canonical word/image, legacy missing-audio, and prompt-card sources. Sparse raw scans resume through an expiring signed cursor without repeating earlier prefixes or exposing raw candidate IDs to the client. Overview summary regressions must separately exhaust and total every applicable source while retaining only bounded previews; incomplete work remains a neutral shell and completed cards expose exact counts without `+`. Wordset-isolation regressions must prove the site-wide legacy option is not hydrated or used even when a title maps locally, while isolation-disabled coverage retains the bounded legacy fallback. Wordless multi-category regressions must prove sibling privacy/scope changes invalidate a completed target card and rebuild it to focused-hydrator parity. Cover canonical Base64URL enforcement (including same-byte padding-bit aliases), empty-but-continuable batches, cumulative same-page legacy/prompt results for nonincremental views, explicit page-one queue resets for invalid/expired/tampered/context-mismatched or pre-disable isolated tokens, and fail-closed token encoding without blank-cursor loops.

```bash
tests/bin/run-performance-benchmark.sh
```

- By default, history is appended to `tests/performance/history/performance-history.jsonl`.
- Latest JSON and Markdown summaries are written to
  `tests/performance/reports/performance-latest.*`.
- Summarize existing history without rerunning the benchmark:
  `node scripts/summarize-performance-history.js`.
- Set `LL_PERF_PROFILE=xl` to use the opt-in XL fixture (`60 x 50 = 3000`
  words), one run per scenario by default, and
  `tests/performance/history/performance-history-xl.jsonl` plus
  `tests/performance/reports/performance-latest-xl.*`.
- Set `LL_PERF_PROFILE=genc` for the production-shaped Genç fixture (`209 x 13
  = 2717` words, per-word images, and 8151 `word_audio` posts). It also seeds a
  fixture-only assigned recorder whose missing-question queue covers all 209
  categories, then measures authenticated settings-hub load, recorder-queue
  initial usability (at least three categories), and navigation-to-all-209-category
  lazy-summary completion separately. Completion is capped at the thirty-six
  requests required for one three-category request followed by six-category batches; ordinary
  category-content invalidation must not restart that structurally scoped stream.
  Search/progress/quiz interactions retain
  the normal 20-second cap; only recorder completion uses
  `LL_E2E_PERF_RECORDER_QUEUE_COMPLETION_MS` (120 seconds by default). Seed it once with
  `LL_PERF_FORCE_SEED=1 LL_PERF_SEED_ONLY=1`, then benchmark with
  `LL_PERF_SKIP_SEED=1`. Genç history and reports use the `*-genc` files under
  `tests/performance/history/` and `tests/performance/reports/`.
- Set `LL_PERF_PROFILE=stress-2x` for the full local stress fixture (`100 x 50 =
  5000` words, 15000 `word_audio` posts) with per-word image/audio posts
  sourced from the local Word Boat media pool when available. This profile writes to
  `tests/performance/history/performance-history-stress-2x.jsonl` and
  `tests/performance/reports/performance-latest-stress-2x.*`.
- For stress runs, seed separately first:
  `LL_PERF_PROFILE=stress-2x LL_PERF_FORCE_SEED=1 LL_PERF_SEED_ONLY=1 tests/bin/run-performance-benchmark.sh`.
  Then benchmark with `LL_PERF_SKIP_SEED=1`. The runner prepares the cold
  durable search index before timing, so do not raise the normal interaction
  budget to hide an incomplete materializer; inspect
  `tests/performance/STRESS_2X_FINDINGS.md` for the historical context.
- Set `LL_E2E_PERF_WRITE_HISTORY=0` for a dry verification run that does not modify the history log.
- Set `LL_E2E_PERF_COMPARE_HISTORY=0` to record metrics without failing on a historical comparison.
- Set `LL_PERF_FORCE_SEED=1` for a full fixture reset, or `LL_PERF_SEED_ONLY=1` when you only want to verify or refresh the fixture.
- Fixture manifest checksums are based on canonical parsed JSON, so CRLF/LF,
  indentation, and JSON object-key ordering do not split comparable history.
  Use `php tests/performance/verify-performance-manifest.php` for the lightweight
  checksum contract. In `--verify-stored` mode the verifier accepts stored JSON
  as its third argument (preferred by the runner) or from stdin for compatibility.
- Canonical checksum history may use one same-version/same-throttle legacy row
  as a migration baseline when no canonical row exists yet; after that, only a
  matching `canonical-json-v1` manifest checksum is comparable.

## Notes

- Compact article headers: `ContentLessonProgressTest` covers zero/one/many prerequisite rendering, localized labels, completion state and safe trailing-parenthesis shortening. The self-contained `content-lesson-compact-header.spec.js` checks initial lesson visibility at 320/390/430px, 44px controls, keyboard disclosure, full accessible names and unchanged desktop/footer presentation; stored lesson titles are never shortened.
- `WordsetTemplateBundleImportExportTest` enforces that imported `wordset_template` bundles are private staging objects, including duplicate/race cleanup and final cache fencing; destination wordsets created from templates are a separate workflow.
- PHPUnit runs against a WordPress test database, not your production site DB.
- Playwright and performance fixtures target the configured Local site. They can mutate Local-site content; the performance seeder deletes only objects already carrying its fixture marker and refuses untagged slug collisions.
- Avoid running multiple PHPUnit commands in parallel against the same `wptests` database; InnoDB deadlocks can produce intermittent false failures.
- Separate databases still share Local service resources. Coordinate with other tasks and keep broad PHPUnit runs clear of release/browser timing checks; do not stop services another validation run owns. See the testing playbook's environment rules for isolated worktree naming and copied-bootstrap safeguards.
- Keep all new tests under `tests/Integration/` and use translation-ready messages in assertions where relevant.
- `run-tests.sh` supports Linux PHP or Local Windows `php.exe` through `bin/php-local.sh` from WSL (`/mnt/c/...`) and Git Bash (`/c/...`); path conversion uses `wslpath` or `cygpath` respectively.
- `install-wp-tests.sh` writes `WP_PHP_BINARY` and `$table_prefix` into `wp-tests-config.php` for Local Windows PHP compatibility.
- Playwright failure artifacts default to `tests/e2e/test-results/` (relative to `tests/e2e/`), and the HTML report is in `tests/e2e/playwright-report/`.
- If `tests/.run-tests.lock` is left behind after an interrupted run, first confirm no PHPUnit wrapper is active, then remove that stale lock before rerunning.
- If needed, set `COMPOSER_PHAR` to a custom Composer PHAR path.
- If `run-tests.sh` fails with `Could not open input file .../tests/vendor/phpunit/phpunit/phpunit`, set an explicit Local PHP binary:
  - WSL: `PHP_BIN=/mnt/c/php/8.4/php.exe tests/bin/run-tests.sh`
  - Git Bash: `PHP_BIN=/c/php/8.4/php.exe tests/bin/run-tests.sh`
- Dictionary browser/import changes should always include `tests/bin/run-tests.sh Integration/DictionaryFeatureTest.php` before the full suite. Public query-shape/admission changes should also run `Integration/DictionaryPublicFilterBoundsTest.php`; dictionary admin-import UI changes should include `tests/bin/run-e2e.sh specs/admin-import-preview-undo.spec.js`.
- One PHPUnit import regression may be skipped on some machines:
  - `ExternalCsvBundleImportTest::test_import_decodes_windows_1255_csv_values_and_generates_quiz_page`
  - This depends on runtime `iconv` / `mbstring` support for reliably round-tripping the non-UTF Hebrew fixture encoding.
