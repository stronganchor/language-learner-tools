# Busy Pictures

The Games page shows the Busy Pictures card when the wordset has an authored
scene with an image and at least six target entries. Pressing Play immediately
opens the game and loads its playable scenes, recordings, speech references,
and learner progress. The card shows the verified scene count after a successful
launch. If every scene has become unavailable, the game explains this and
disables Play. Closing the game during loading cancels the request.

During exploration, taps alternate between the word
and its introduction when both are available. Each pictured copy can be
tapped and highlighted separately. The glow spreads farther outside each
object than inside it. Broad shapes pick up a soft inner rim. Narrow stems,
handles, and other small details keep their original color at the center.
A voice match highlights every visible copy of the matched object in the
scene. When a learner says an accepted alternate word,
the confirmation uses the recording for the word they said. Narration and answers play
without interruption from rapid taps. Scene exits wait for narration to
finish, and learners can close the game at any time.
Tapping any visible part of a doorway or gateway opening advances to the next
scene, including when another object overlaps it or much of the opening is cropped.
The opening stays unlit on touch or mouse clicks. Keyboard focus remains
visible until the transition starts. A short two-note cue plays as the scene
changes. New vocabulary audio takes priority over the cue.
Objects seen beyond doorways and
windows can be configured for voice matches, while taps go to the doorway
or window. The idle questions choose from objects that can be tapped.

An authored first-tap animation can accompany a word and take the place of its
usual glow while it plays. The Farmyard rooster crows before its word. The
River fish makes a ripple and blows bubbles while its word plays. The Woodland
rabbit flicks its ears while its word plays. Each effect runs once per scene
visit during free exploration. A question or a spoken
match leaves the effect available for later. With reduced motion enabled,
the same recordings play while the picture stays still.

Opening the game requests browser fullscreen. On a touch screen, the game
also requests a landscape lock once fullscreen starts. If either request
fails, the game still fills the page and rotates its scene into landscape on
a phone held in portrait. The browser or device may show its own fullscreen
exit instructions. The art scales proportionally to fill the screen and crops
at the edges. On scenes with a focus box, the camera frames the main
activity and the exit together, with space around both. A wider screen
reveals more scenery at the sides. When the screen shape forces a tighter
crop, the camera keeps the exit in view first. Scenes without a focus box
retain the playable areas where space allows. If less than half of the
exit is visible, a Next scene control also appears.

At least half of a region's filled area must be visible for it to respond to
taps, voice matches, or questions. A word with multiple copies stays available
as long as one copy is visible enough. The game reevaluates visibility after a
resize or rotation and discards any question whose answer has left the view.
When the browser supports screen wake lock, the game
keeps the display awake while it is open and visible, including during
hands-free play. Closing it or switching away releases the wake lock.

A question can play after the learner pauses. While the question plays, the
game ignores incorrect choices and celebrates the first correct choice. The
spoken “yes” and introduction follow as soon as the question ends. After the
question, an incorrect choice plays “no” and the selected object's
introduction, then repeats the question so the learner can try again.
During a question, a pointer tap just outside the answer's outline or on a
smaller object nested inside it can count as correct. For example, a book on
the bookshelf can earn credit for the bookshelf and highlight that shelf.
During exploration, the same tap plays the book's recording.
Near a narrow object such as a pencil or swing rope, a tap can reach the
object from a small distance measured on the screen. A tap farther away
still plays the table or other background object underneath.
The success chime uses `media/busy-pictures-correct.mp3`, leveled to remain
audible when it plays over a question.

The microphone lets the learner say a word hands-free. If the on-device ZIPA
model is missing, the control offers to download it. Busy Pictures shares this
model with Word Stack. The browser asks for microphone permission on first use.
The learner can mute the microphone at any time. Recording stops when the tab
is hidden or the game closes. On a later visit, recording can start
automatically when the model is installed, browser permission is already
granted, and the learner has left the microphone on.

Each launch selects a scene from the current rotation, preferring the most
learned words and breaking ties randomly. The browser remembers the rotation
for the wordset and learner. Guests get the same scene coverage with random
ordering. An authored exit in the picture can link directly to another scene.

Signed-in learners earn word progress through the shared study tracker.
Progress is attributed to the hotspot's word and a lesson the learner can
study. Learners can still explore hotspots in lessons they have hidden.

- Playing a recording by exploring a New word moves it to In progress. The
  Games page counts that first listen once.
- Answers to questions use Practice scoring. Choosing the wrong object counts
  as a miss on the word asked about, and a correct retry gets the usual credit.
- Identifying an object by voice before the game has said its word in the
  current play session uses Self Check scoring. An accepted close match gets
  the usual partial credit.
- After hearing a word in the game, identifying it by voice earns a correct
  Practice answer for the recording type last heard. Each word can earn one
  free-speaking credit of each kind per play session, including across scenes.

## Authoring

Store the list of scenes in the wordset's
`ll_tools_busy_pictures_scenes_v1` term metadata. Each scene contains these
fields:

- `id`: a unique stable slug
- `titles`: titles keyed by interface language, with `en` as the fallback
- `image_id`: the ID of a publicly viewable image attachment
- `focus_box`: an optional `[left, top, width, height]` in image percentages.
  Mark the main subject, such as the fruit stall. The camera also includes
  the authored exit and adds four percentage points of margin where possible.
  It keeps at least 45% of the image area visible when the screen shape allows.
- `inactive_regions`: optional contours that ignore pointer taps, including
  nearby-object assistance and question credit. They use the same `outline`,
  `holes`, or `box` shapes as targets. Mark only the visible areas to keep
  silent. Exits still take priority, and keyboard and voice targets remain available.
- `targets`: one entry per `word_id`. Use `regions` for each visible copy of
  the word. A region can have an `outline` of `[x, y]` points measured in
  fractions from the image's top-left corner (0 to 1), plus optional nested
  `holes` for gaps inside the silhouette. Trace a flowering plant with
  its foliage and blooms, and a path along the visible walking surface.
  A rectangular region uses `box`
  with percentages `[left, top, width, height]`. An existing top-level
  `box` serves as the fallback when there are no valid regions. Give each
  word up to 32 regions, with at most 128 points per ring, eight holes per
  region, and 768 points overall.
  When furniture hides part of an object, trace each visible section and give
  the sections the same `instance` number from 1 to 32. A tap on one section
  then highlights the visible portions of that object together. Use a
  different number for a separate object, or omit it for a single outline.
  Optionally provide `voice_alias_word_ids` with up to four distinct IDs of
  other words in the same wordset. An alias needs an eligible ZIPA isolation
  reference. Saying an alias plays its own audio and outlines all
  its copies. If an alias fits multiple words, the active question can
  identify which word the learner means. All copies of a word share one
  question and one progress record.
  Optionally provide `accepted_answer_regions` on a container or surface
  to count taps on related objects that extend past its outline. Each of
  its up to 64 entries is `[child_word_id, child_region_index, answer_region_index]`.
  Use zero-based indices within the two words' region lists in that scene.
  A word defined by a single box uses index zero. Reference the specific
  shelved book or tabletop object and its supporting shelf or table.
- `exit`: an optional `box` with the same coordinates as a target. Set a
  destination scene ID as `nextId`. Set an accessible name via `label` or
  localized `titles`. If a scene has no playable destination, its exit
  continues the scene rotation.
- `tap_effect`: optional first-tap animation. Set `type` to `fish-bubbles`
  and `word_id` to a fish target facing right for a water ripple and rising
  bubbles during its recording. For `rooster-crow`, set `word_id` to the
  scene's rooster target and `neck_outline` to a tight
  comb, beak, and neck contour in the same coordinates as a target outline.
  Keep the neck base inside the bird's upper body and leave space for the
  comb to lift. For `rabbit-ears`, set `word_id` to the rabbit and provide
  `ear_outlines` as a list of two point rings. Put the slanted ear on the
  left side of the picture first and the upright ear second. The first moves
  outward and the second lifts. Trace each ear from its base around the tip
  and back using the same coordinates as a target outline. An invalid or
  missing ear outline leaves ordinary taps and recordings available. An
  optional `action_word_id` references a public word in the same wordset whose
  introduction plays after the target's name. The bundled crow is excerpted from
  [Benchill's public-domain rooster recording](https://commons.wikimedia.org/wiki/File:Rooster_crowing_small.ogv).

This example gives one word two independently clickable copies.

```json
{
  "word_id": 42,
  "regions": [
    { "outline": [[0.1, 0.15], [0.22, 0.14], [0.25, 0.28], [0.12, 0.3]] },
    { "outline": [[0.64, 0.48], [0.74, 0.49], [0.75, 0.61], [0.63, 0.6]] }
  ]
}
```

On launch the game checks up to twelve authored scenes in manifest order. Each scene
needs six to forty distinct public words from the wordset. A target needs a
public isolation recording. Attached public recordings of type `introduction`
and `question` supply the additional audio. Where ZIPA is enabled for the
learner, authored targets can also use a public isolation recording with IPA
as a speech reference. The scene manifest supplies the roster for speech
recognition.

For the short replies, set the wordset's `ll_tools_busy_pictures_yes_word_id`
and `ll_tools_busy_pictures_no_word_id` term metadata to the IDs of the words
for “yes” and “no”. Their public isolation recordings supply the replies.
Use the full image as the coordinate reference. Keep key objects near the
middle, leave room to crop around the edges, and check the exit and touch
areas on wide desktops and landscape phones. After publishing, press Play in a
signed-out browser to confirm the scene count and that the media loads.
