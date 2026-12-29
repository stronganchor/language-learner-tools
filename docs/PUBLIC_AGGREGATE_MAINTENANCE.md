# Public aggregate maintenance

Some public pages need materialized data whose cold generation takes several
bounded batches: dictionary lookup/browse rows, exact wordset-button lesson
counts, and recorder category summaries. A shared fleet cron runner can leave
these jobs behind unrelated overdue work even when the source/cache builders
themselves are healthy.

Managed sites can install an independent server schedule for:

```sh
wp ll-tools public-aggregate-worker --max-seconds=8 --max-batches=6
```

`includes/lib/public-aggregate-worker.php` directly calls only the three known
builders. It does not invoke arbitrary WP-Cron hooks, send messages, or run
recurring events. Each invocation gives every due materialization family one
turn before another batch from the same family. Progress continuations can run
in the same invocation; dictionary failures and count-source backoff remain
delayed. The defaults are eight seconds and six batches; arguments are clamped
to 1–20 seconds and 1–100 batches.

The time budget is checked between batches. Install an outer process timeout,
use the site's existing cron lock shared with its ordinary runner, and retain
the server's load/pool health gates. This schedule is a per-site operational
choice and is never installed automatically by the plugin update.

The currently executing single event stays scheduled throughout its callback.
Its own attempts to unschedule that event are blocked; its typed continuation
is written atomically with retirement of the consumed event. A process killed
before checkpoint leaves the original work retryable. A failed database read
does not mean completion, deleted scope, or zero results. Compare-and-swap
checkpointing preserves concurrent unrelated events and source changes.

Dictionary batches require a verified persisted rebuild state before retiring
their event. Counts retain their exact wordset list and viewer identity and
respect the existing raw-word/prompt budgets and backoff. Recorder callbacks
return the exact next offset/targeted slug scope; the worker uses the recorder's
stored public locale and bundled translations, then restores the CLI locale.
This matters because translated category labels participate in recorder catalog
generation. Proven deleted recorder scopes are retired; uncertain reads retry.
Recorder continuations also retain their no-progress attempt count and progress
witness. Both ordinary cron and the dedicated worker use the same retry delay;
the worker accepts the original seven-field event and its nine-field backoff
continuation, and checkpoints the latter without dropping its retry state.

An authorized recorder overview visit schedules a manifest check for its wordset,
recorder, and recording-type filters. The first check runs after one minute.
Subsequent checks run every five minutes while the scope is recently active.
They enqueue bounded repairs for the pending categories, including edits by
other people while the recorder is away. The activity marker expires after a
week and is renewed at most daily. Ordinary WP-Cron also runs recorder repairs
in the recorder's public locale. The recorder header counts unique missing
item/type pairs across completed categories. A pending category keeps the
total pending. The bounded scans collect identities beyond the two card previews.

The homepage stores complete lesson totals in a non-autoloaded public option and
a site-specific option for each viewer who needs private counts. These totals have
no time expiry. Publishing a lesson, adding its first category and wordset
IDs, creating an unlinked preview and promoting it to a public lesson rotate
the exact HTML and worker generation. The last confirmed totals stay visible
while the worker checks quiz eligibility, just as for quiz edits. A new
category's first owner, self-source and default public visibility are part of
initial setup. Only the latest raw term insert in this request qualifies.
Linking a lesson, writing a snapshot or switching sites ends that exception.
Unpublishing, deleting, moving or hiding a linked lesson, changing access or
changing an existing isolation mapping invalidates saved totals immediately.
A publication during a snapshot write leaves the refresh queued.
When a new wordset expands the visible scope, the navigation can display
previously confirmed numbers for existing cards in the same audience. Missing
numbers stay pending. The navigation manifest supplies links and ordering only.
Ordinary signed-in learners can use the public result when it covers all their
visible wordsets and they have no private category grants or hidden child
content. An open page polling for counts can use a completed worker result
that also covers empty courses. A stale result never ends a poll as complete.
The regression lives in `WordsetButtonsShortcodeTest`.

Homepage counts reuse completed category eligibility for one week across edits
to other categories and lesson presentation. The progress catalog and membership
maps reuse small, stable category ID ranges after localized edits. Catalog pieces
are retained for a month by default. A successful bounded quiz eligibility check
can satisfy smaller thresholds for a week. Exact totals and resumable maintenance
keep their own paths. Changes without a proven category scope continue to
invalidate dependent results. Keys retain the category content version, structural and
unknown/failsafe epochs, minimum word count, builder schema, and exact viewer
identity/capabilities. Each batch discovers at most 100 lesson pairs (hard cap
250), with at most eight cold eligibility scans and the existing raw/prompt
budgets. Final totals still require a complete current count generation.
Public polling can renew a signed, unexpired status token for the same normalized
scope when content changes; malformed or expired tokens cannot renew.

`tests/Integration/PublicAggregateWorkerTest.php` is the focused guard for
allowlisting, budgets, family fairness, held dictionary leases, callback
interruption, failed reads/checkpoints, recorder backoff continuations, locale
restoration and racing cron writes.
Keep source-specific completeness tests in `DictionaryBrowseLookupTest`,
`WordsetButtonsShortcodeTest`, and `WordsetRecorderQueueOverviewResourceTest`.

After installing a schedule, verify the command under the site's normal owner
and PHP runtime, observe cursor progression without visiting the public page,
and confirm that completed state is reused by the public response. Preserve
ordinary cron and unrelated site configuration.
