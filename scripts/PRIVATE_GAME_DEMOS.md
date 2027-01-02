# Course games and private previews

Dragon Hatchery and Hungry Monsters appear in the regular online Games catalog
for eligible courses. Direct links use `?ll_game=dragon-hatchery` or
`?ll_game=hungry-monsters`. Both launch through the standard guest or learner
endpoint. The owner-only section is reserved for the remaining previews and
admin links. Keep its access check separate from the public games.

## Games attached to lessons

These links are off by default. Set `ll_tools_lesson_activities` on the
wordset term only after reviewing the assignments for that site. Its values
use the word category IDs owned by that wordset. For example, to prepare a
change, read any existing assignments and merge the relevant entries.

```php
$key = 'll_tools_lesson_activities';
$links = get_term_meta($wordset_id, $key, true) ?: [];
$links['map-labels'] = [
    'categories' => $map_category_ids,
    'map' => 'biblical-geography',
];
$links['family-tree'] = ['categories' => $family_category_ids];
```

Save only the intended entries via `update_term_meta`. To withdraw an
activity, unset that entry and save the rest, or delete the term meta
when it is empty. The hooks invalidate the wordset cache. Each list takes
up to 64 positive integer category IDs. Never infer assignments from titles.
The resolver requires a current, published, accessible vocabulary lesson.
It honors course visibility, ignored lessons and the young profile limits.

On the WordPress wordset edit screen, administrators can change **Lesson
activities** for each existing assignment. The default shows a game button
beside each assigned category's quizzes and a banner on the vocabulary page.
Choose **Show one card at the end of each linked level** for a shared activity
in a leveled course. This sets `placement` to `level-card` and replaces those
repeated links with one illustrated card per visible level after the last
lesson and video. Supply an optional `quiz_number` such as `55.5` for a
localized quiz title or leave it empty to use the game name. Returning to
buttons removes both display fields while preserving all assignments.

Either placement keeps one banner on the linked content lesson. These games
remain outside selection, counts, study goals and progress. Links ending
in `#ll-level-55` open that level if it is available. The map uses
`ll_activity_level` to return to its course level. A video launch uses
`ll_activity_from` to return to the related video.

Signed-in learners also see an optional action on the level of their
last matching study session. Opening it dismisses that suggestion for the
tab until study changes. Learn and Practice keep their existing actions.

A numbered map card can use the same direct link as a quiz. For example,
`55.5` on Biblical Hebrew Level 55 uses `/biblical-hebrew/quiz-55-5/`.
The first number identifies the level to return to. The existing lesson
router handles these links without a rewrite flush. Exact pages and real
or ambiguous lesson aliases retain priority. Keep the assigned number
stable for bookmarks. Renumbering the map changes its direct link.

The original `?ll_lesson_activity=map-labels&ll_activity_lesson=POST_ID`
link still works for bookmarks, video launches and other levels. The
route rechecks the assignment and returns a 404 for an invalid launch.
The two maps use five labels each.
First-try results stay in the current game. The map has no Games card.

The two WebP maps use [Natural Earth](https://www.naturalearthdata.com/about/terms-of-use/)
water and land features and [Mapzen Terrain Tiles](https://registry.opendata.aws/terrain-tiles/)
relief. Keep the [terrain credits](https://github.com/tilezen/joerd/blob/master/docs/attribution.md)
in the game. The coordinates in `includes/pages/lesson-map.php` are percentages
of the square image, with a feature point followed by a label position.

An assigned Family Tree opens the existing course tree with all its cues.
The direct link still needs a live, usable definition. Its public Games
card moves to the end for courses with a family assignment. Removing the
assignment restores the original card position and preserves the tree.

## Family Tree

The full Games page offers Family Tree at `?ll_game=family-tree`. The old
`?ll_demo=family-tree` link still opens it. Set the wordset term meta
`ll_tools_family_tree_live` to `1` after reviewing the definition and checking
course and lesson visibility. Unset it to withdraw the game without losing
the definition. The card stays out of the private demo list and lesson-filtered
views. The game does not submit scores, coins or study events.

Use a site-specific associative array in wordset term meta
`ll_tools_family_tree` or the filter of the same name. The filter receives
the stored value and the wordset term. Do not put media URLs in the definition.
The server resolves visible course media on each authorized load.

- `people` maps stable person IDs to `x` and `y` in portrait widths, a
  word ID in `photo` or a public image ID in `attachment`, and an optional
  `crop` containing center x, center y and width as percentages of a square
  photo. Position each person once.
- `families` lists `parents` (one or two IDs) and `children` (zero or
  more IDs). Place partners on the same row and children on the next row.
  Optional `kind` values `engaged` and `step` draw dashed links.
- `speakers` holds one to four selectable IDs. The first is the default.
- Each entry in `cues` needs a reference ID in `from`, a list of target
  IDs in `to`, the course `word` ID, a recording `kind` and a `group`
  key. Use `alsoFrom` for two reference people, e.g. their mother.
  Pin a particular audio ID in `recording` if needed. The same group key
  accepts every valid answer to that sound from the selected speaker.
  Set `tourOnly` for examples unsuitable for a single-answer question.
  Multiple targets are always excluded from practice. Listening visits one
  example per distinct word ID, preferring the selected speaker's version.
  List the father before the mother in the core family. The tour starts with
  the immediate family, covers each parent's branch in that order, then visits
  separate examples. Adjacent examples share a camera view where space permits.

Practice plays the shared answer sound before repeating the word. A miss keeps
the same recording. After two misses on that prompt, one valid portrait pulses
until success or a new question. Reduced motion keeps the outline still.
Manual replay keeps the hint. Taps during feedback do not count as guesses.

Keep disconnected households as separate examples. Every cue's targets
must be reachable from its reference people through the supplied families.
Check these paths in both orientations. Rerun `WordsetGamesTest` and the
Family Tree and private demo browser specs after changing the contract.

## A day in the village

Köyde bir gün opens a full-screen outdoor and indoor walk at `/koyde-bir-gun/`.
The private Games card appears only with the complete runtime installed in
`.zo-bingol-explorer/yayla/` one level above the WordPress root. Keep the
assets outside the web root and the plugin archive. See
`ll_tools_village_demo_types()` for the exact filenames. Serve the binary
files unchanged because the player unpacks them.

The page, card and every file require `ll_tools_game_demos_allowed()` on
the Bingöl Merkez course. Test direct GET and HEAD requests as the owner,
a guest and another signed-in account. Other users should receive a private
404 for every route, including images and audio.

## Word Rush

Word Rush (Kelime Yarışı) is public on eligible course Games pages.
Use `?ll_game=word-rush`. The old `?ll_demo=word-rush` link also opens the
public game. The card uses the normal Games catalog and launches its own
paged deck on Play. The `ll_tools_word_rush_deck` action checks a nonce
and course access for every request. Each card needs a usable picture
and a published isolation recording. Like Bubble Pop, Word Rush excludes
a word from targets and distractors if any lesson in this course shows its
picture with a title or translation in a quiz prompt or answer. Only Bingöl Merkez uses the original cross-lesson studied deck. Elsewhere,
Word Rush respects the Bubble Pop lesson settings and the viewer’s hidden lessons. Only a small buffer of
pictures and recordings is preloaded.

Word Rush also excludes picture-in-picture art from both decks. Check the
resolved attachment in `ll_tools_word_rush_has_inset()`. This covers shared
images while ordinary photos in the same lesson remain eligible, including
Yapayım, Yapalım and pictures with empty speech bubbles. For new insets, set
attachment metadata `_ll_tools_picture_in_picture` to `1` or use a standalone
`pip`, `inset` or `picture-in-picture` token in the original filename. The
helper lists the reviewed older attachments without these markers.

Guests use a single starter page and see their game points without account
writes, personal bests or coin awards. Bingöl Merkez uses its original Level 1
window. Other courses start with the owned picture starter and can draw
from up to four visible lessons to find six mutually compatible choices.
Only show their card after the catalog confirms the starter is playable.
Signed-in learners use learned and in-progress course words. Request a
starter with an empty cursor and `starter=1` only after exhausting a deck
with fewer than six compatible pictures. Only authenticated learners may
read their study pages or use `ll_tools_word_rush_score`.

Use the shared game priorities for the current course and day. Word Rush
includes Hard alongside Due, Starred and In Progress. Unfinished goals
and words that count toward multiple goals get priority. Before a daily
board exists, rank fresh stars and live progress in bounded batches using
the learner's review intervals. Opening the game never creates a board.

Start with outstanding goal IDs and fresh stars, then rotate through the
study index from a random position and wrap once. Read at most 192 candidate
IDs and return up to 48 cards per request. A short-lived learner and course
transient keeps the initial ID order stable while Practice answers change
goal credit. Its opaque cursor carries no lists. Recheck eligibility on
every page. Send only `game_priority` with each authorized card.
Rank both the decoded queue and the pictures ready to call. Shuffle ties
and lane positions, honor picture conflicts, and prefer unheard words on
small decks before repeating a goal.

A failed or incomplete deck download gets up to two retries with the same
cursor within the loading deadline. If six compatible cards are ready, a
temporary failure on the next page lets play start while the deck refills.
An access error during startup discards the partial board. Reload reopens
the Word Rush link with fresh Games and Practice credentials.

Each call, including a replay, reserves at least 1.4 seconds before the
pace-dependent gap of at least 250 ms. Short clips finish in silence.
Longer clips play in full at normal speed while the board slows to cover
one ordinary clip's distance. This lasts through playback even after an
early correct tap. Only call a new picture once it is fully visible with
its center in the bottom 40% of the field. Wait for a fresh candidate if needed.
Already called pictures remain playable above halfway, including on resume.

Follow [Start games with one action](../docs/USER_INTERFACE_GUIDE.md#start-games-with-one-action).
Both the Games card and direct link request audio immediately. The loading ring
and progress bar stay visible while the deck loads. The first word plays once
the board, tab and audio context are ready. A blocked audio context gets a
speaker button. If the browser grants permission later, play starts on its own.

Deal only the two bottom rows. The first call comes from those pictures.
Unused slots stay hidden until they wrap below the board.

Play continues until the learner exits. A tapped square stays empty until
it scrolls off the top. Fresh pictures enter only from the bottom. Up to four spoken
words can remain on screen. A hit resolves its own target. A backlog or
repeated mistakes slow movement and reduce new calls to two, then one,
without invalidating words already heard. Correct taps rebuild speed.
A distractor counts against the oldest open call and marks only that word
as a retry. Letting a tile drift out slows the game without scoring an error.
For signed-in learners, the first deliberate attempt records exposure.
Each answer uses the online Practice tracker, including its recording type
and retry queue. Pausing or
closing flushes pending answers. Resuming after a pause or tab switch replays
the newest unanswered recording from the beginning and preserves its retry
state. If all calls have cleared, play continues without a replay.

A clean tap earns 10 game points. The multiplier rises to 2×, 3×, 4× and
5× on the fifth, tenth, fifteenth and twentieth consecutive first-try hits.
A wrong tap or expired call resets the streak. A correction earns 5 points
and leaves any new streak intact. A turquoise gem marks points on each hit,
in the header and on the scorecard. A wrong tap shows a red cross.
Expirations show neither effect.

Closing an active or paused run shows the score and longest streak.
Signed-in runs submit the final point total once. The server compares it
with the account's best for this site and course under a lock. Only a confirmed improvement
earns a trophy and confetti. A zero total reads the record without writing.
These private, self-reported points are independent of Practice. Reduced
motion keeps the feedback still and the trophy visible without confetti.

The coin total on exit matches [family points](../docs/FAMILY_PROFILES.md#family-points).
Count one coin for each successfully queued Practice exposure, including
the first wrong attempt. Retries, corrections, and untouched pictures add
no more coins. Only the Practice events credit the main page. Never submit
the game score or the displayed coin count as extra family points. Show the
upload icon while progress is pending. Launch one coin per exposure on
exit, independent of the record request. Skip the shower for reduced motion.

Test the server selection in `WordRushTest`, the counters in
`UserProgressPracticeRecordingTypesTest` and the browser in the two Word Rush
specs. Intercept Practice events and positive scores when testing with the live owner account.

## Do What I Say

Do What I Say (Dediğimi Yap) remains a private preview. The owner can use
`?ll_demo=do-what-i-say` on the Bingöl Merkez Games page to open it directly.
Only `ll_tools_game_demos_allowed()` grants access to the card and launcher.
`js/wordset-game-demos.js` passes the localized labels and plugin asset root
to `LLDoWhatISay.open()`. This preview uses a fixed set of recorded commands.
It skips the lesson selector, public game catalog, study credit and offline exports.

The current demo requires WebGL 2, Web Audio and gzip DecompressionStream.
The game enters the room immediately. Open the audio context in the Games card
click and queue the first cue as soon as the scene and recording are ready.
On a direct link, browsers may require a touch before audio becomes audible.
Show the pulsing speaker until then and hold the hint timer. Chapters advance
automatically. The four tabs let learners jump to another scene during a turn.
Keyboard activation uses the same targets. Wrong actions replay the cue and
a delayed hand hint models the gesture.

- Room (14 turns). Tap the closed door panel to knock, the handle to open,
  or swipe left to open and right to shut. Tap or drag the cupboard or lamp.
  Find the clock, piano and flower. Drag the chair out from the table, then
  tap Emir or the chair to sit or stand. A down swipe sits and an up swipe
  stands. Keep these three commands together. Switch to the side view only
  after the pull and stay there through the rise. The piano is a separate
  station. Play it only after standing and identifying it.
- Desk (7 turns). Wash, wipe the stain, eat, write on the page, toss the
  pencil, drink and hand over water. A pencil tap writes before the page
  is filled and passes the pencil afterward. A paper tap or stroke writes.
  A deliberate drop on the teacher or page takes precedence over the tap.
  Drag the glass to the teacher or tap the glass again after drinking.
- Toys (10 turns). Tap or swipe toys up and down. Tap the empty mat to put
  a toy back. Drag the cow to the teacher or tap her. Preserve opposite-side
  pairs at both aspect ratios. Keep low drags over their own mats and lift
  above the front row before crossing.
- Places (7 turns). The teacher describes the apple's position. Tap a spot
  or drag the apple. Either chair counts for a singular description.
  Distinguish the two gaps between chairs and between chair and box.

Only the teacher cues are bundled. The source classroom videos and Blender
project stay outside the plugin. As with the other games, the launcher is private and the media URLs
are ordinary static plugin files.

To regenerate the model, open the original Ev Eşyası production tree with
Blender 4.5 in background mode. Keep the original passages, atelier and home
directories adjacent. The exporter works in memory and leaves the file intact.

    blender -b passages/Gecisler.blend --python-exit-code 1 -P scripts/do-what-i-say/build.py -- media/do-what-i-say

Emir's wrists turn independently of his sleeves. The hand poses grip toys,
operate the door lever and pinch the cord. The teacher reaches with both
hands and supports the cow before Emir releases it. The eight full-body
Emir parts share his standing coordinates. Keep shoes at ground height.
The seated pose in js/do-what-i-say-emir.js uses the exported knee and
ankle pivots, a fixed camera and a seat sized to Emir's legs.
The binary contains gzip-compressed indexed geometry, vertex colors and
alternate poses consumed by js/do-what-i-say-scene.js. Use the corresponding
teacher-only cuts from the First 14 collection plus the door knock and cow
handoff from the full recording list. For cupboard-open.mp3 use the second
take of “Ina dwolav hak” in 20251104 ber hak.mp4 from 77.321 to 78.367
seconds. Encode each mono clip at 32 kHz and 80 kbps without file metadata.
Use the Bingöl Merkez published question tracks for flower (Vıl, word 3526,
audio 3529) and clock (Sâ'ât, word 3875, audio 3878). Decode these files as
WAV before encoding the game copies. In Recording-list.csv order, the
remaining room additions use 17–19, 32 and 124. Desk uses 24, 30, 42–44,
56 and 58. Places uses 106–112. Run do-what-i-say.spec.js to exercise all
37 recordings across 38 turns with the real model on phone and desktop.

New courses enable automatic picture games on creation. The Word Sets form
can turn that default off. Explicit lesson settings, including an empty
selection and settings inherited from a source lesson, win over the default.
The starter selector prefers the course starter and checks up to twelve
eligible lessons with at most 64 pictured, recorded words per lesson.
Space Shooter has a separate check because Bubble Pop, Frog Pond and
Dragon Hatchery skip captioned pictures. A saved game starter takes priority.
Existing courses keep their game settings. When they have a saved picture
starter, Word Rush and Hungry Monsters follow Frog Pond's lesson policy.
An unset lesson is eligible. A saved exclusion still wins.

The Bingöl decks require reviewed clips. Other courses that opt into Dragon
Hatchery with an owned starter can still teach with isolation audio alone.
Hungry Monsters adds a direct home shortcut for the 5–9 group and children
turning four this year. A legacy 0–4 profile without a birth year stays excluded.
Keep the advanced gender quiz separate. Both games respect hidden child content.
Signed-in choices record Practice results. Introductions and replays do not count. Both games stay out of offline exports.

Elsewhere, Hungry Monsters requires masculine and feminine labels and
published isolation and introduction recordings by the same speaker.
Use only clips already offered to learners. Skip transcript-based hints
and keep pending transcriptions out of the game. Require both genders
across distinct pictures. Reserve space for the less common gender
when sampling up to 60 candidates from visible Bubble Pop lessons.

In Bingöl Merkez both games sample the current viewer's visible Bubble Pop lessons across levels,
taking at most five words from each of twelve lesson windows before loading media.
The windows rotate hourly so the catalog count and launch use the same sample.
The games shuffle the pictures for each round. Reject captioned words, unsupported images and prompt
support cards. Only Hungry Monsters requires singular gender. Dragon
Hatchery needs a distinct reviewed question and checks image conflicts
against both that prompt and the isolation. Each egg gets three clips
alternating introduction and isolation, starting with either, like Learn.
Questions, retries and replays use the question recording.

Hungry Monsters keeps one word per picture and reserves space for both genders
before the 36-word launch cap. If only one gender is available, the game stays
unavailable for that sample. Each round, including Play Again, picks three
masculine and three feminine words, taking review priorities first within each
gender. Smaller pools use the longest round with at most one extra word of
either gender. Shuffle the chosen pictures before teaching them.

The bounded decks include legacy WAV recordings with MP3 filenames.
Only these local WAV files are cached with a corrected extension under
`uploads/ll-tools-game-audio/` so WebKit receives the correct media type.
The cache is disposable. Original files and other lessons are unchanged.

## Scene sources

- [Hungry Monsters](hungry-monsters/README.md) introduces the dealt pictures
  in order. The corresponding monster points during the introduction, voices its cue,
  then the picture moves into its slot. As soon as a recall picture appears,
  accept taps, dragging and keys 1 or 2. An answer cancels the current flight
  and recording. Without an answer the cues play in order (isolation, blue
  `oh`, pink `ah`), including on a miss or replay. Each monster shuffles
  four intonations independently of the word. Use a single sustained vowel
  with short fades for the mouth animation. After four seconds
  in the ready state, both arrows appear. A reviewed
  question plays only if it has the matching standalone agreement word
  (`ho` or `ha`) without the opposite cue. Answering interrupts the hint.
  A successful feeding plays the shared apple crunch, a chime and the
  narrator's introduction. Both the vowels and the bites follow the audio
  clock. Leave the jaw resting during narration. See `hungry-monsters-voices.py`
  and `hungry-monsters-munch.py` for audio sources and rebuilds. When editing
  a recording, check the jaw and bite timing in `js/hungry-monsters-scene.js`
  against the new audio.
- [Dragon Hatchery](dragon-hatchery/README.md) uses each egg's three
  correct recalls to advance a keyframed Blender timeline. The same
  joint movements are rendered into fallback loops for non-WebGL devices.
  The valley goes behind the picture layer, and a transparent foreground
  canvas keeps eggs and dragons in front of the pictures and their halos.

The game scripts import a scene module at launch using the plugin version as
a cache key. Both modules use the same local Three.js ES module. The minified
module and adjacent MIT license can be regenerated in the plugin directory
using Node and npm.

```sh
npm install --prefix test-results/3d --ignore-scripts --no-audit --no-fund --no-save three@0.180.0 esbuild@0.25.12
node test-results/3d/node_modules/esbuild/bin/esbuild test-results/3d/node_modules/three/build/three.module.js --bundle --format=esm --minify --legal-comments=inline --outfile=js/vendor/three-0.180.0.module.js
cp test-results/3d/node_modules/three/LICENSE js/vendor/three-LICENSE.txt
```

When upgrading Three.js, change all scene imports together and keep the license.
Run `private-game-demos.spec.js` and `dragon-layers.spec.js` with Chromium and `WordsetGamesTest` for
the PHP access checks. Check the live desktop and mobile scenes, including
correct and wrong answers, with real recordings. Devices without WebGL 2
use rendered views of the Blender scenes with the same game logic.
Dragon Hatchery uses still poses when reduced motion is enabled.
