# Progress word selection

## Numbering a course with unpublished lessons

For prerequisite-based wordsets, the lesson sequence normally starts at 1 and
advances by one at each prerequisite depth. A course can preserve a gap by
storing a PHP array of jumps in the wordset term metadata
`ll_tools_wordset_curriculum_level_numbers`. For example, `[3 => 5]` numbers the
first four levels 1, 2, 5 and 6. Keys are one-based graph positions. Values are
the actual course numbers. Level 1 remains the starter. Use integers from
2 through 1024 and keep each number greater than the preceding level. A
malformed sequence prevents loading the curriculum until it is corrected.

The level catalog, lesson badges, activity scope, content lesson order and
per-learner review settings all use the resulting numbers. Existing category
IDs, raw prerequisites, stored lesson slugs and word progress stay unchanged.
Check existing review intervals and completions before renumbering an active
course. Remove the jump when the missing lessons join the graph. Verify the
public catalog and signed-in Progress after each change.

## Selecting words

The Words tab on a wordset's Progress page has a native **Select** dropdown.
It stays available at portrait phone widths even when the Last column is hidden.

- **All** clears the search and word filters, then selects the current category
  scope. In normal word-progress mode this includes words beyond the loaded page.
- **Filtered** appears only while a search, summary pill, category filter, or
  column filter is active. It keeps those filters and selects every match.
- **Learned**, **In progress**, **New**, **Starred**, **Hard**, and **Due for
  review** replace the word filters/search with the named group and select it.
  The existing selection bar launches the group in the chosen study mode.
- Once a word is **Learned**, it keeps that status. A missed learned word
  also appears under **Hard** for additional practice. Correct answers
  can clear the Hard flag.
- A completed curriculum level opens with a green checkmark. The
  checkmark explains that all the words in that level are learned. A newly
  completed level celebrates with a chime and confetti when its card comes
  into view. Saved completion is linked to the learner's eligible vocabulary.
  New or newly visible words can reopen the progress bar, and resetting
  progress clears the saved completion. Hard, Starred, and Due for review
  still update independently.
- Applying a summary pill, search, category filter, or column filter selects
  the matching scope and immediately reveals the study actions. Pills
  still toggle their filter off on a second tap. Clearing the selection hides
  the actions until another filter or selection action. The older-words pill
  uses purple and a clock icon.
- **Due for review** uses the learner's review intervals on a curriculum
  wordset. The overview, Progress count, filtered rows and selection of all
  matching IDs use the same course queue. The overview's daily activity starts
  with the oldest due words. Its remaining count drops as the learner answers
  those words in Practice. The next launch resumes the unfinished goal. After
  the goal is complete, the overview can offer another group while the Progress
  page still shows the full overdue queue. Flat wordsets use 30 days. A
  previously studied, due phrase can represent its learned component words
  in the current scope. A correct learning, practice, or self-check outcome
  on that phrase credits the corresponding review date. An exposure or an unsuccessful
  attempt alone leaves the base word eligible for direct review. New and
  hard base words retain their own progress. Links can compose through
  learned intermediate cards. Each distinct due phrase keeps its own place.
- The daily **In progress** goal includes all practice-eligible words in
  progress, up to 50. A correct Practice answer for an in-progress word marked
  Hard counts toward both goals. A smaller unfinished goal picks up newly studied
  words on refresh. A finished goal stays complete until the next day.
- The overview's daily **Learn** goal recommends up to 12 new words. Each
  new word introduced in Learn that day counts once, including words chosen
  from Progress or a lesson marked as already known. The goal button offers
  only as many additional words as the learner still needs. Picture and
  text sets play back to back in one session, with a single progress bar
  and results after the last set. A later launch resumes with the remaining
  words.
- The overview's daily **Gender** goal picks one of the three Gender stages
  and includes eligible words from across the course. The oldest eligible words
  needing reinforcement take priority. The goal fits in a single quiz of up to
  10 words for the introductory stage or 15 for a review stage. A later launch
  uses the remaining words at the same Gender stage.
  Gender appears ahead of the vocabulary goals because a correct answer in
  Gender can also count toward Due for review, In progress, Hard, Starred, and
  Practice learned words when the same word is eligible. The Gender goal only
  counts answers from Gender quizzes.
- With fewer than 20 words due at the start of the board, **Practice learned
  words** takes the difference between 100 and the due count, rounded to the
  nearest ten and limited by available words. If at least 20 eligible learned
  words have reviewed isolation transcriptions, 20 of those slots go to a
  separate **Self check** goal that appears after the other goals are complete.
  Every completed Self Check answer, including an incorrect answer or “I don’t
  know,” counts once per goal word. If you leave early, the goal keeps credit
  for the rounds you finished.
  The two activities use separate words, and Practice puts the earliest review
  deadlines first. With too few eligible Self Check words, all the slots go to
  Practice.
- Admins and course managers see **Review transcriptions** first on each
  wordset they can edit when recordings are flagged for orthography review.
  The goal is independent of lesson progress and works on flat catalogs and
  courses with levels. An empty or unfinished short queue picks up new flags
  on refresh. Finished goals stay complete until the next site day.
  Each item automatically plays its recording
  and shows the word’s picture when one is available. Approve the existing
  spelling or edit it first. Each approval counts toward
  the goal of up to 50 per wordset each day and records a correct Practice answer, which can also
  advance the learner's other eligible goals. Skip sends the recording to the
  back of the queue without earning credit. The review saves the spelling heard
  in that recording and clears its orthography flag. It preserves the word's
  title, IPA, and other review flags. Spelling edits and reversals queue
  validation to run in the background. If the approval is interrupted, use
  **Retry** to resume it with the same text. An approval that already earned
  credit stays counted while the next recording loads. Use **Undo last
  approval** to restore that recording’s previous spelling, return it to the
  front of the queue, and remove its daily review and Practice credit. A
  recording or study result changed since approval may need manual review.
- The **Last** column, its date filters, and their totals use the later of
  direct study and a correct review through a linked card. The date comes
  from that learner's recorded outcome, including outcomes before a link
  was added and outcomes in another lesson of the same wordset. A pending
  phrase can represent a component in the queue without giving it a recent
  study date. Removing a link recalculates these totals on the next request.
  Direct answers, mastery, and study history retain their recorded values.
  Use the wordset `context-review` automation route to maintain the links.

## Contracts and owners

- `includes/pages/wordset-pages.php` owns initial controls and localized labels;
  `js/wordset-pages.js` owns options, filter state, selection, and launch fencing.
- `includes/user-progress.php` supplies `summary.older_words` in summary-only,
  paged, and selection-ID payloads. Count during existing aggregate passes; do
  not add another whole-wordset hydration or a per-pill request.
- Word age is recalculated from UTC last-seen timestamps on every analytics
  request; the membership cache does not freeze progress timestamps or counts.
  An open Progress page refreshes hourly while visible and when returning to a
  tab whose last successful analytics request is at least a minute old. Hidden
  tabs skip automatic requests; open activities defer the refresh until close.
- Exact selection snapshots for Older or Last filters expire after a minute,
  measured from the request start. Launch must resolve fresh matching IDs after
  expiry so words crossing an age boundary can enter the selection without a
  new study event. Other filters retain their existing snapshot reuse.
- A requested group immediately creates a filter-bound selection descriptor,
  without taking IDs from the previous table. Pure summary groups reuse the
  displayed summary count; combined filters show a loading count until their
  own response arrives. The Select dropdown and mode buttons remain available
  while table analytics loads. Launch uses the authoritative ID-only lookup,
  independently of the slower table refresh; an unknown count never borrows
  the previous filter's total. Known-empty selections hide the actions.
- Summary pills and Select are available from the initial page shell, before
  the first analytics response. Unresolved counts retain their loading mask;
  choosing a group must not wait for counts or table rows before exposing
  Practice and resolving its exact IDs independently.
- Full analytics reuses the authoritative category catalog's effective
  `prompt_type` and `option_type` for gender eligibility. Do not recount media
  or resolve category fallbacks a second time for each category; missing
  catalog configurations alone may use the compatibility resolver.
- Another filter change cancels the previous intent. Failed table analytics
  preserves the descriptor and cannot block the independent launch lookup.
  Choosing the same preset after a failure also requests fresh table results.
  An active launch keeps its exact ID count if table analytics arrives later.
- Table autoload pauses during a full analytics/filter refresh and after a
  failure. Scrolling or rotating a phone must not queue redundant refreshes
  that discard an otherwise useful response or leave Select disabled.
- A complete unfiltered page can reuse explicit candidate IDs. A paged All
  selection uses `__all_words__` as its client selection identity and an empty
  server filter, retaining the existing `selection_ids_only` lookup and bounded
  launch plan. Do not implement All by loading every table page.
- Filtered gender-table selections retain the existing locally displayed
  gender-eligible selection behavior; named progress groups switch back to
  ordinary word progress, as summary pills do.
- Each Progress launch shuffles the selected words. The bounded planner
  shuffles eligible targets within each category before forming chunks, so a
  large selection can open with a different batch even when the exact filtered
  IDs are reused. It retains every target and shuffles the completed batches
  within their mode's priorities. Gender batches stay within their assigned
  levels.
- Fresh Learn launches order selected targets by the learner's last-seen time,
  preferring unseen and least recently studied words. Equal-recency targets
  can shuffle within their category. A recently studied set moves behind
  remaining sets for Hard, Starred, other filters, and exact word selections.
  Recency applies before bounded set formation and across compatible
  presentation groups. Small or sparse selections can still need repeated
  words to form playable sets.
- A Learn question hides its category heading when the displayed answer choices
  mix categories. Introductions and questions with choices from one category
  retain their heading.

## Focused verification

`UserStudyAnalyticsTest` verifies randomized opening batches retain the entire
filtered ID scope at Zazaca scale. It also verifies older counts and equivalent
Last/summary filters without hydrating selection rows, including fresh counts
with a warm membership cache. `wordset-page-progress-loading.spec.js`
verifies complete selection scopes, both older-word study modes, empty/failing
filters, retry recovery, immediate actions before table responses, mobile refresh concurrency,
pending selection, bounded launches, and age-based analytics/selection freshness.
`wordset-progress-mobile-layout.spec.js`
checks the native control and table layout across phone widths and themes.
Both browser harnesses supply their own page and API responses and can run with
the installed Playwright CLI while Local HTTP is stopped. PHP integration tests
still require the isolated WordPress test database.
