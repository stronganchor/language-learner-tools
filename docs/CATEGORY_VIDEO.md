# Category videos

Open **LL Tools Utilities → Category Video** as an administrator. Choose a word
set, exact category, and optionally a speaker, then **Load words**. Select up to
30 words and use the arrows to reorder them. **Load more words** reads the next
batch; the page explicitly reports when the full category has been checked.

Choose portrait (1080×1920), landscape (1920×1080), or square (1080×1080), one to
three repetitions, and a pause after each recording. Optional thinking time
shows the picture before the written answer and audio. The title is editable;
word labels come from the source data. Prepare the preview, play it, then create
the video. Settings or selection changes require a fresh preview. A completed
download remains available until a replacement succeeds; its selection/settings
disclosure and earlier-settings notice identify the retained output after edits.

Creation runs in real time in the visible browser tab. The download uses MP4
when the browser can encode H.264/AAC, otherwise WebM. The result includes the
original recordings at their original speed and pitch. The tool does not use
the microphone, synthesize speech, upload the finished video, or publish it.
Review the downloaded video before publishing it elsewhere.

## Source and rendering boundaries

- The page and AJAX require both `manage_options` and `view_ll_tools`, plus
  nonce `ll_tools_category_video`. Sources are scoped by current wordset and
  category visibility and exact category ownership/membership.
- `ll_tools_category_video_sources` pages wordsets, categories, then speakers
  with a 100-row keyset. Speaker discovery groups recordings by speaker ID
  before paging and joins display names for the page in the same query. Missing
  user records keep their speaker IDs and use a localized fallback label.
  `ll_tools_category_video_items` reads 25 candidate words at a time and returns
  an explicit continuation cursor and skipped reasons.
- Only published, non-password-protected words and isolation recordings are
  considered. The first positive speaker metadata row takes precedence over legacy author
  fallback. The newest suitable recording is selected deterministically,
  examining at most 20 matching recordings per word.
- Flagged recording text is excluded. Unflagged nonempty `recording_text` is
  kept literally; an empty recording label uses the canonical target-language
  word text. This does not assert that every unflagged legacy record was manually
  reviewed. IPA-only review flags do not change the spoken clip/orthographic label.
- Existing image links/copies and thumbnails are read without creating isolated
  image copies, regenerating attachments, or changing metadata. Missing media
  is reported explicitly. Cross-origin audio needs CORS permission; media
  failures stop preparation rather than silently removing words.
- Browser preparation is capped at 30 words, 30 seconds per recording, 15 MiB
  per fetched file and ten minutes per output, with aggregate download/audio
  memory limits. Only selected media is fetched, with three concurrent workers;
  native audio decodes are serialized across renderers, including canceled work.
  PCM WAV duration and decoded size are checked before native decoding. Other
  formats require a finite duration from browser metadata, seeking when needed
  for browser recordings. Decoded duration and retained bytes are checked again
  before use. Codec-specific native allocations can exceed the retained size.
- Pagination appends catalog rows once; reordering moves existing nodes and
  preserves selection/focus. The loaded list still grows, so large-category
  mounted-list, SQL and canvas costs remain profiling work.
- Nested source failures return a retryable error without advancing the item
  cursor; failed-read caches are evicted. Confirmed missing media retains its
  explicit skipped reason. Discovery, filtering and item speaker attribution
  use the same rule.
- Preview and export use the same timeline and draw function. WebAudio owns
  recording timing; Canvas draws the complete image without cropping. Export
  combines canvas and audio-destination tracks, never device microphone tracks.
- Stop, hidden-tab interruption, decode errors, recording errors and page exit
  release their operation's resources. A stopped render cannot publish a result
  into a subsequent render. Unsupported recording environments fail explicitly.

## Code owners and tests

- `includes/admin/category-video-export.php`: page, localized UI configuration,
  and page-only asset loading; loaded only with the existing admin modules.
- `includes/lib/category-video-data.php`: read-only data selection and guarded AJAX.
- `js/category-video-export.js`: source selection, ordering, pacing, preparation,
  preview, cancellation and download lifecycle.
- `js/category-video-renderer.js`: reusable browser renderer without a WordPress
  dependency, suitable for another LL Tools surface later.
- `css/category-video-export.css`: scoped, responsive admin layout.
- `tests/Integration/CategoryVideoDataTest.php`: source scope, provenance,
  review flags, query failure, bounded paging, grouped speaker cursors and
  missing user labels, and protection against image mutations.
- `tests/e2e/specs/category-video-export.spec.js`: real browser encoder/decoder,
  audio/video tracks, media failures and cancel/restart; generated media fixtures.
- `tests/e2e/specs/category-video-admin.spec.js`: authenticated admin UI with
  controlled media/source responses and native video export.
- `tests/e2e/specs/category-video-controller.spec.js`: isolated controller
  recovery, retained-download provenance, localized errors and incremental
  1,000-row pagination with stable nodes/focus/selection.

Run PHP tests through `tests/bin/run-tests.sh`; run the admin browser test through
`tests/bin/run-e2e.sh`. The standalone renderer test can run directly through the
installed Playwright CLI without WordPress. Fixture recordings do not substitute
for listening to the chosen vocabulary recordings before publication.
