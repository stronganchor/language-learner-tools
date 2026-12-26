# LL Tools Performance Benchmarks

The benchmark suite is opt-in because performance timings are noisier and slower
than normal regression tests.

## December 12 maintenance measurements

These local measurements used isolated WordPress 7.0.2, PHP 8.4 and synthetic
media. Other tests ran concurrently. No history or budgets changed.

- On the default large fixture, the throttled legacy URL reached 301 headers
  after 167 ms and the following canonical cache hit after another 180 ms.
  The direct canonical control reached headers after 173 ms. Ready times were
  10.038 and 9.875 seconds. A second legacy check measured 180 and 169 ms to
  headers and 9.980 seconds to ready. The earlier 11.396-second Local redirect
  remains unexplained on its original worker stack.
- On the 209-category Genç fixture, three alternating fresh WP-CLI processes
  per implementation called `ll_tools_get_wordset_page_categories` with all
  IDs, deferred previews and the normal hidden batch size, then
  `ll_tools_wordset_page_render_hidden_batch` with two previews per card.
  The scoped implementation at `68efae88` took 472 queries and a median
  271.2 ms. Batch epoch reads and reuse of primed ownership took 68 queries
  and 157 ms. Each run returned identical HTML for 12 cards with 197 IDs
  remaining. An empty scope returned immediately without SQL. These timings
  precede the additional shortcut for identical image and total counts.
- The same fixture's full translation response had 209 categories, 209
  lessons and 157,762 JSON bytes. The first 50 categories used 11,415 bytes.
  The first 50 lessons used 27,012 bytes. These are uncompressed payloads.
- After a guarded summary reset, one recorder-only cold/warm pair completed
  all 209 cards in 74.118 and 13.674 seconds. A second reset with browser media
  blocked yielded 58.112 and 12.595 seconds. Each cold run made 36 summary
  requests. Neither warm run required one. The table shows per-request medians.

| Recorder run | Browser time to headers | Body download | PHP through admin_init | Total PHP | SQL within PHP | Decode to DOM |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Cold | 1,307 ms | 65 ms | 672 ms | 1,296 ms | 227 ms | 4 ms |
| Cold, media blocked | 943 ms | 66 ms | 508 ms | 905 ms | 157 ms | 2.8 ms |

Server times used request-start, hook and shutdown timestamps with
`SAVEQUERIES` enabled. Phases overlap. PHP startup and SQL changed between
runs, so the difference cannot be assigned to media alone. The recorder used
one assigned scope and generated fallback media. Retain the six-category
default until measured with other assignments and realistic media.

See [Category Video profiling](category-video-profile.md) for the separate
speaker lookup and browser list measurements.

## Local profiling

For a read-only Audio Processor count profile against existing Local data, run
`wp eval-file tests/performance/profile-audio-processor-counts.php --user=<staff-user>`
from the matching WordPress installation (use the absolute script path when
outside the plugin directory). It prints three helper timings, scoped exact
counts, recording-row totals, and both SQL `EXPLAIN` plans. It requires a
`.local`/`.test` home host, this exact checkout, and `view_ll_tools`. The script
does not create queue data: an empty/small processing queue cannot establish
large-queue performance, even when many published recordings exist.

For a synthetic pending-queue comparison in the isolated PHPUnit database:

```bash
LL_TOOLS_AUDIO_PROCESSOR_PROFILE=1 tests/bin/run-tests.sh --filter AudioProcessorCountPerformanceTest
```

This opt-in test profiles 200 and 2,000 pending recordings over 400 words,
checks exact queue/duplicate totals, and saves timings/plans under ignored
`test-results/audio-processor-counts/profile.json`. It uses transactional SQL
fixtures and performs no recording upload, processing, or main-site data edit.
Do not run it concurrently with Local-backed regression/browser timings.

Run from the plugin root:

```bash
tests/bin/run-performance-benchmark.sh
```

The runner:

1. Resolves the selected profile. Caller environment overrides `.env.local`,
   which overrides `.env` for caller-tunable settings; named profiles fix one
   manifest/history/report tuple.
2. Computes the selected manifest's `fixtureVersion` and `canonical-json-v1`
   checksum.
3. Unless seeding is skipped, reuses only an exactly current fixture or reseeds
   fixture-tagged content and users.
4. Always verifies the stored fixture option after seeding. With
   `LL_PERF_SKIP_SEED=1`, this is a read-only check that fails on missing,
   legacy, or mismatched version/checksum state. The runner passes this small
   JSON value as an explicit verifier argument because piped stdin is not a
   reliable UTF-8 transport when WSL launches Windows PHP.
5. Completes and verifies the selected target wordset's durable category-search
   index through bounded batches outside the timed browser scenario. Terminal,
   retry-backoff, stalled, signature-drift, and indexed-count states fail before
   Playwright; stale unpublished generations are drained in bounded cleanup
   batches before the target's scheduled hook is cleared. This preparation also
   runs with `LL_PERF_SKIP_SEED=1`.
6. Locks every currently exported `LL_E2E_PERF_*` value before `run-e2e.sh`
   reloads environment files, requiring the manifest, history, report, and
   verified checksum values.
7. Runs `tests/e2e/specs/performance-benchmark.spec.js` and writes history and
   reports for the selected profile, subject to `LL_E2E_PERF_WRITE_HISTORY`.

### Comparing changes within one plugin version

The saved fixture checksum describes the course data. A public HTML cache hit
can still contain a previous checkout's script list when the plugin version
stays the same. Disabling the browser cache does not invalidate that HTML.

Before timing an enqueue change, inspect the rendered script tags and the
`X-LL-Public-Static-Cache` header. On the disposable site, resolve the selected
fixture's wordset IDs and confirm their fixture markers. If the list is
nonempty, use `ll_tools_purge_public_static_cache(['wordset_ids' => $ids])`
to refresh just those pages. An empty criteria array would purge the entire
public cache. Verify the expected scripts on the next render and subsequent
cache hit, then run the same warmups and throttle profile for each revision.
Compare `totalResourceTransferBytes` alongside first actionable time. This
metric covers subresources and excludes the HTML document.

For a plain course with no curriculum or staff review, expect
`wordset-pages.js` without `wordset-levels.js`. Verify curriculum and
transcription-only pages with `WordsetPageDeferredStudyCatalogResourceTest`.

### Fixture validation

Manifest checksums use recursively key-sorted canonical JSON, so Git/Windows
CRLF conversion, indentation, and object-key order do not split otherwise
comparable benchmark history. Run the lightweight PHP contract directly with
`php tests/performance/verify-performance-manifest.php`. In
`--verify-stored` mode the stored JSON may be supplied as the third argument
(the runner's cross-runtime-safe path) or through stdin for compatibility.
Numeric manifest fields must be integers within JavaScript's safe integer range
so PHP and Node produce the same canonical representation.

The default fixture is intentionally modest for routine release-to-release
checks. For thousands-of-words coverage, use the opt-in XL profile:

```bash
LL_PERF_PROFILE=xl tests/bin/run-performance-benchmark.sh
```

The XL profile uses `tests/performance/fixtures/performance-wordsets-xl.json`,
targets `benchmarkTargetSize: "xl"`, defaults to one run per scenario, and
writes history to `tests/performance/history/performance-history-xl.jsonl` plus
latest reports to `tests/performance/reports/performance-latest-xl.*`.

For the closest routine reproduction of the Genç production growth dimensions,
use the opt-in Genç profile:

```bash
LL_PERF_PROFILE=genc LL_PERF_FORCE_SEED=1 LL_PERF_SEED_ONLY=1 tests/bin/run-performance-benchmark.sh
LL_PERF_PROFILE=genc LL_PERF_SKIP_SEED=1 tests/bin/run-performance-benchmark.sh
```

From Windows PowerShell when `bash` resolves to WSL, put the variables inside
the WSL command instead of relying on preceding `$env:` assignments (which are
not imported unless `WSLENV` is configured):

```powershell
bash -lc 'LL_PERF_PROFILE=genc LL_PERF_SKIP_SEED=1 LL_E2E_PERF_RUNS=1 tests/bin/run-performance-benchmark.sh'
```

Confirm the runner prints `Using LL Tools performance profile: genc` before
accepting the result; otherwise it measured and may reseed the default fixture.

The Genç profile uses
`tests/performance/fixtures/performance-wordsets-genc.json`, targets 209
categories with 13 words each (2717 words), per-word images, and three audio
rows per word (8151 audio rows). It also creates one fixture-tagged
`audio_recorder`, assigns that recorder to the benchmark wordset, and requests
both isolation and question audio while seeding only isolation audio. This
produces bounded but meaningful queue work in all 209 categories.

The `2026-09-25-genc.2` fixture opts into truthful attachment dimensions and a
real WordPress `medium` derivative. Source discovery is capped at 24 images,
and the seeder creates at most one verified derivative per materialized source
file; the 2717 attachment rows reuse that bounded physical pool instead of
performing thousands of redundant resizes. The default, XL, and stress
fixtures keep their existing media contract. If the active WordPress image
editor cannot create and read back the selected derivative, Genç seeding fails
before deleting the current fixture instead of silently benchmarking full-size
files as medium previews. GD or Imagick must therefore be enabled for the PHP
process that runs the Genç seeder. A process-local override is sufficient (for
example, invoke the WP-CLI PHP binary with `-d extension=gd`); no global PHP
configuration change is required.

Authenticated scenarios measure the settings hub, recorder-queue initial
usability, and the separate navigation-to-completion time for all lazy summary
batches. The lazy-completion samples retain the category counts observed when
the driver takes over, the exact final count, and the bounded AJAX request
count and maximum concurrency since navigation began. The driver repeatedly
scrolls the dedicated sentinel into view and waits for each viewport-triggered
serial batch; it does not click a continuation control. The run fails on a
summary load-error state, if it does not expose at least three initial
categories, finish with all 209, or exceeds thirty-six summary
requests (one three-category request followed by six-category batches), or if
more than one summary request is ever in flight.
The stream generation depends on ordered category identities and
recorder/wordset/filter scope, so ordinary per-category content invalidation
refreshes affected cards without restarting that bounded stream. Genç history is written to
`tests/performance/history/performance-history-genc.jsonl`; latest reports are
written to `tests/performance/reports/performance-latest-genc.*`. Set
`LL_E2E_ADMIN_USER` and `LL_E2E_ADMIN_PASS` in `tests/.env.local`; these are the
manager credentials, not the generated recorder account.

Recorder completion samples also retain navigation-to-completion and strict
interaction-phase summary request durations/response-start timings, media
resource counts and transfer/encoded bytes, and a bounded list of slow media.
Response waiting includes network contention and is not a PHP-only measurement.
For a paired media-isolation diagnostic on the same verified fixture, run:

```bash
LL_PERF_PROFILE=genc LL_PERF_SKIP_SEED=1 LL_E2E_PERF_RUNS=1 LL_E2E_PERF_WRITE_HISTORY=0 LL_E2E_PERF_COMPARE_HISTORY=0 tests/bin/run-performance-benchmark.sh
LL_PERF_PROFILE=genc LL_PERF_SKIP_SEED=1 LL_E2E_PERF_RUNS=1 LL_E2E_PERF_RECORDER_BLOCK_MEDIA=1 tests/bin/run-performance-benchmark.sh
```

The second command blocks image/media requests only for recorder completion,
uses the separate `recorder-media-blocked-v1` diagnostic/report suffix, and
disables history comparison/writes. It keeps all normal budgets unchanged and
must never be presented as normal user-visible page performance. Separate
cold/warm cache state when interpreting the pair.

Add `LL_E2E_PERF_RECORDER_ONLY=1` to measure only the recorder completion
scenario. It uses `recorder-only-v1` and a `-recorder-only.json` report suffix;
combining it with media blocking uses the media-blocked identity instead.
Both diagnostics disable historical comparison and writes. A failed recorder
scenario attaches its partial request timings (including in-flight elapsed
time), media bytes, and remaining placeholders without turning failure into a
successful sample; prior completed scenarios remain in the partial diagnostic.

### Recorder summary server profile

Use the tracked WP-CLI profiler when the browser completion result needs to be
separated into PHP/SQL cache-rebuild cost. Run cold first and warm second as
separate WP-CLI processes from the plugin root:

```bash
wp eval-file tests/performance/profile-recorder-summary.php cold 80 180
wp eval-file tests/performance/profile-recorder-summary.php warm 80 180
wp eval-file tests/performance/profile-recorder-summary.php reset
```

The profiler refuses any fixture except the checksum-verified, fixture-tagged
Genç wordset and recorder. It requires exactly 209 categories, 13 words per
category, and the normal six-category server batch. The cold phase deletes only
the 211 exact derived recorder-summary keys (catalog, manifest, and one key per
category); it never flushes a broad cache or changes content. Work is capped by
the supplied batch and wall-time limits (hard maxima: 120 batches and 300
seconds) and eight attempts per category. Catalog and fixture verification are
deliberately outside the timed interval. Incomplete work exits nonzero and the
JSON output retains remaining slugs and per-batch timing/query evidence.

Use `reset` immediately before each arm of a paired recorder browser diagnostic.
It reproduces the unfocused recorder-page selection and fails before deletion
unless that page would select the checksum-verified, tagged fixture recorder.
On success it deletes the same 211 exact keys as `cold`, reports the selected
recorder ID, assigned-recorder count, locale, normalized recording-type scope,
and cache schema, then exits without rebuilding. Run each browser arm in a
fresh process after its own successful reset. Confirm the reset scope matches
the browser context and do not compare arms whose initial loaded and placeholder
counts differ.

The 2026-09-25 Local server baseline on the older `2026-07-13-genc.1` fixture
completed all 209 categories in 35 batches. Cold
rebuild took 26,191.566 ms and 6,295 queries after 211 exact-key deletions; the
separate warm process took 296.970 ms and 3 queries. These are server-only
diagnostics, not browser latency or a user-visible performance budget.
The old normal/media-blocked browser arms started with different summary cache
states and cannot establish a media-isolation improvement. The corrected
`2026-09-25-genc.2` preview fixture starts a new baseline; never compare its
browser times to the old full-size-image fixture as a production speedup.
On September 25, the corrected fixture's single cold normal and media-blocked
arms both started at zero loaded / 209 placeholders after independent guarded
211-key resets. Both missed 120 seconds: normal reached 171/209 with 2,280,301
media bytes and a 3,845 ms summary-request median; blocked reached 99/209 with
zero media bytes and a 5,879 ms median. Concurrency stayed at one. This pair
does not establish a causal media speedup or regression. The October 23 HTTP
diagnostic below adds phase evidence; repeated matched runs and broader scopes
remain under `MAINTENANCE_BACKLOG.md` issue `AUDIT-2026-09-18-08`.

#### Recorder HTTP phase diagnostic

Recorder-only and media-blocked diagnostics also install a test-only browser
probe from `tests/e2e/helpers/recorder-http-phases.js`. It forwards `JSON.parse`
arguments, revivers, results and exceptions unchanged, records only the shape
of successful recorder-summary responses, and observes when their expected
cards have reached the DOM. It does not change the production recorder code.
The regular benchmark does not install the probe. The isolated
`recorder-http-phases.spec.js` verifies parser compatibility, applied/pending
card behavior, and exclusion of failed or unfinished network samples.

The diagnostic records these separate observations:

- Request-start to response-start wait, and response-start to response-end
  body download, using Playwright network timings. Waiting includes throttling,
  transport and server queue/request work; it is not a PHP-only timer.
- Native JSON decode duration, and the interval from decode completion until
  a mutation observer sees the expected cards. The latter includes response
  callbacks and microtask scheduling, rather than claiming isolated render time.
- The next animation-frame opportunity after DOM application. This is a
  pre-paint callback and does not prove that painting has completed.
- Gaps from one response end to the next request start. These include the
  scrolling benchmark driver and must not be attributed solely to runtime
  scheduling. Network/client correlation remains null when the clocks or
  response state do not establish a valid match.

For a cold/warm pair, run the guarded `reset` command above once, then run this
command twice in separate processes without another reset. Preserve the first
report before the second overwrites the diagnostic report path:

```bash
LL_PERF_PROFILE=genc LL_PERF_SKIP_SEED=1 LL_E2E_PERF_RUNS=1 LL_E2E_PERF_RECORDER_ONLY=1 LL_E2E_PERF_WRITE_HISTORY=0 LL_E2E_PERF_COMPARE_HISTORY=0 tests/bin/run-performance-benchmark.sh
```

On October 23, a working tree based on `ea473a8d` completed this pair with the
unchanged 120-second budget and the standard 150-ms/1600-kbps profile:

| Initial recorder cache | Initial loaded / placeholders | Final loaded | AJAX requests / max concurrency | Navigation to completion |
| --- | --- | --- | --- | --- |
| Cold, after exact 211-key reset | 0 / 209 | 209 | 36 / 1 | 53.284 s |
| Warm, fresh browser process | 209 / 0 | 209 | 0 / 0 | 6.070 s |

The cold arm captured 36 decode/DOM samples. Its rounded network summaries
reported 952-ms median request wait (42.167 seconds summed), 1-ms median body
download (58 ms summed), and 162-ms median inter-request gap (5.893 seconds
summed). Native decode had a 0-ms median and 0.4-ms maximum; decode-to-DOM had a
2.1-ms median and 4.7-ms maximum. Thirty-five samples correlated to response end;
the first unmatched sample stays null. The warm arm needed no summary AJAX,
so it supplies no warm per-batch network/decode sample.

The canonical `2026-09-25-genc.2` fixture was reseeded through the owned-fixture
guard because the prior stored profile did not match. It retained 209 categories,
2,717 words and 8,151 audio rows, but used generated 64-by-64 PNG and silent WAV
fallback media because no external source pool was configured. These timings
therefore describe this Local fixture and one cold/warm pair, not production
media performance, an improvement over September's different media, or proof of
all access scopes. Reports, logs and the exact reset result are under ignored
`test-results/recorder-http-phases-20261023/`; no history was written. Separate
HTTP-server/PHP/database attribution and repeated varied-scope runs remain open.

#### Fresh-process recorder request profile

The local-only companion separates one-process WP-CLI helper time from the
repeated WordPress bootstrap and request work paid by browser AJAX. On Windows,
run it from the plugin root with the PHP executable and Local's `wp-cli.phar`:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\tests\performance\profile-recorder-summary-fresh-process.ps1 `
  -PhpPath 'C:\php\8.4\php.exe' `
  -WpCliPath 'C:\path\to\Local\wp-cli.phar' `
  -ManagerLogin 'codex'
```

`-ManagerLogin` may be omitted when `LL_E2E_ADMIN_USER` is set. `-WpRoot`
defaults to the WordPress root containing this plugin checkout. Before any
cache deletion, the runner reads the site's `home` option and refuses hosts
other than localhost or names ending in `.localhost`, `.local`, or `.test`.
It then reuses the checksum/tag-guarded `reset` phase above, which deletes only
the exact 211 fixture cache keys and proves the browser-selected recorder.

The runner invokes three separate PHP processes in this fixed order:

1. `first-cold6` requests fixture categories 1-6 after the exact-key reset.
2. `later-cold6` requests still-cold categories 7-12.
3. `warm6` requests categories 1-6 again from a new process.

Each probe rejects non-CLI execution, enables `SAVEQUERIES` before `wp-load.php`, checks the local host,
canonical manifest checksum, stored seed identity, fixture markers, 209-by-13
shape, deterministic category slugs, manager permissions, recorder assignment,
generation, and six-item batch contract before accepting the result. It calls
the existing production batch builder once; it does not invoke the exiting
AJAX handler or add production telemetry. Manager identity is established with
`wp_set_current_user()` after core bootstrap, so bootstrap and authorization
figures are reported separately and must not be described as cookie-auth
timing.

The JSON reports authoritative batch-builder wall time, WordPress/bootstrap,
guard, authorization, and serialization timings and query totals. Its catalog,
source-signature/generation, summary-scan, render, and cache buckets are only
`SAVEQUERIES` caller-stack attribution of database time, not PHP phase timers.
The five slowest batch queries contain elapsed time and caller stack but never
SQL text or values. A second top-ten table aggregates count, total/average, and
maximum database time by the final non-`wpdb` caller in WordPress's outer-to-
inner stack plus its nearest LL Tools parent. Including both disambiguates
shared WordPress metadata/query helpers without disclosing SQL. The runner
deliberately emits no full-stream extrapolation:
three selected batches do not prove that every request has the same cost.

For a before/after diagnostic, save the entire JSON from two otherwise
identical invocations as, for example, ignored
`_codex_temp/recorder-performance-YYYYMMDD/fresh-before.json` and
`fresh-after.json`. Do not run either arm concurrently with browser, WP-CLI,
fixture, or PHPUnit work. Require the same fixture version/checksum, IDs,
generation, local host, PHP/WP-CLI configuration, ordered phases, and successful
211-key guard in both files. Compare like-named phases using authoritative
batch wall time, query count/database time, caller aggregates, resolved/pending
counts, and response bytes. Treat a single pair as bottleneck evidence, not a
benchmark or a general production speedup claim; repeat matched pairs before
setting a performance budget.

Run the no-WordPress static safety contract separately:

```bash
php tests/performance/verify-recorder-summary-fresh-process-profiler.php
```

For full local stress coverage, use the opt-in stress profile:

```bash
LL_PERF_PROFILE=stress-2x LL_PERF_FORCE_SEED=1 LL_PERF_SEED_ONLY=1 tests/bin/run-performance-benchmark.sh
LL_PERF_PROFILE=stress-2x LL_PERF_SKIP_SEED=1 LL_E2E_PERF_RUNS=1 LL_E2E_PERF_COMPARE_HISTORY=0 tests/bin/run-performance-benchmark.sh
```

The stress profile uses
`tests/performance/fixtures/performance-wordsets-stress-2x.json`, targets
`benchmarkTargetSize: "stress2x"`, creates `100 x 50 = 5000` words, and gives
each word a `word_images` post, attachment metadata, and three `word_audio`
posts for a 15000-recording stress shape. It uses existing Word Boat media when
available, materialized into a small fixture-local pool. Override the source
locations or pool size with:

```bash
LL_PERF_WORDBOAT_ROOT=/mnt/c/Users/messy/OneDrive/Websites/wordboat
LL_PERF_SOURCE_IMAGE_DIRS=/mnt/c/path/to/images
LL_PERF_SOURCE_AUDIO_DIRS=/mnt/c/path/to/audio
LL_PERF_SOURCE_IMAGE_LIMIT=24
LL_PERF_SOURCE_AUDIO_LIMIT=24
```

Stress history is written to
`tests/performance/history/performance-history-stress-2x.jsonl`; latest stress
reports are written to `tests/performance/reports/performance-latest-stress-2x.*`.
See `tests/performance/STRESS_2X_FINDINGS.md` for the latest local baseline and
historical cold-search findings. The current runner completes that bounded
materialization before browser timing instead of enlarging the interaction
budget.

Summarize existing history without reseeding or opening a browser:

```bash
node scripts/summarize-performance-history.js
node scripts/summarize-performance-history.js --history tests/performance/history/performance-history-xl.jsonl --scenario wordset-xl
node scripts/summarize-performance-history.js --history tests/performance/history/performance-history-stress-2x.jsonl --scenario stress2x
node scripts/summarize-performance-history.js --limit 10 --format json
```

Change `fixtureVersion` whenever fixture shape changes. Historical regression
comparisons require at least three runs and select only clean Git records with
the same run count, fixture version, throttle profile, and matching manifest
checksum when both records have one. Each scenario also carries a fingerprint
of its route, readiness contract, primary metric, and action-specific workload.
A changed scenario contract is reported as `NEW BASELINE` instead of being
compared with semantically different timing data. Increment `comparisonVersion`
and update `comparisonSemantics` whenever a scenario's measured readiness point
or workload changes. Dirty runs still produce reports but are not appended to
history.
When canonical checksum history is introduced for an existing fixture, the
new run may compare once with the newest same-version/same-throttle legacy row
whose raw file hash varied by line endings. After any canonical row exists,
only matching `canonical-json-v1` checksums are comparable.
The one-time legacy history-row comparison exception does not authorize fixture
reuse. The stored WordPress fixture option must always contain the exact
selected version and `canonical-json-v1` checksum.

Useful overrides:

```bash
LL_PERF_FORCE_SEED=1
LL_PERF_PROFILE=xl
LL_PERF_PROFILE=genc
LL_PERF_PROFILE=stress-2x
LL_PERF_SEED_ONLY=1
LL_PERF_SKIP_SEED=1
LL_E2E_PERF_RUNS=5
LL_E2E_PERF_WRITE_HISTORY=0
LL_E2E_PERF_COMPARE_HISTORY=0
LL_E2E_PERF_REPORT_FILE=tests/performance/reports/performance-latest.json # default profile only
LL_E2E_PERF_MAX_REGRESSION_RATIO=0.2
LL_E2E_PERF_MAX_REGRESSION_MS=500
LL_E2E_PERF_RECORDER_QUEUE_COMPLETION_MS=120000
LL_E2E_PERF_HISTORY_FILE=tests/performance/history/performance-history.jsonl # default profile only
```

Progress, settings-hub, and recorder-queue scenarios use the shared E2E admin credentials, so set
`LL_E2E_ADMIN_USER` and `LL_E2E_ADMIN_PASS` in `tests/.env.local`.

The regression rule is intentionally conservative: a scenario fails only when
the current median is slower than the previous matching history record by more
than both `LL_E2E_PERF_MAX_REGRESSION_RATIO` and `LL_E2E_PERF_MAX_REGRESSION_MS`.
