# Busy Pictures

Busy Pictures appears in a wordset's Games catalog when it has at least one
usable authored scene. During exploration, taps alternate between the word
and its introduction when both are available. Narration and answers play
without interruption from rapid taps. Scene exits wait for narration to
finish, and learners can close the game at any time.

The game fills the visible browser page. On a phone held in portrait, the
scene rotates to landscape inside the page. Opening the game keeps the
browser's own fullscreen mode unchanged.

A question can play after the learner pauses. While the question plays, the
game ignores incorrect choices and celebrates the first correct choice. The
spoken “yes” and introduction follow as soon as the question ends. After the
question, an incorrect choice plays “no” and the selected object's
introduction, then repeats the question so the learner can try again.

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
- `targets`: entries with `word_id` and `box`. Use percentages of the full
  image as `[left, top, width, height]`, measured from its top-left corner.
  Optionally provide `voice_alias_word_ids` with up to four distinct IDs of
  other words in the same wordset. An alias needs an eligible ZIPA isolation
  reference. Saying an alias selects the same hotspot and plays its usual
  audio. If a name fits multiple hotspots, the active question can identify
  which one the learner means. Each hotspot contributes one word to the scene
  size and its learned-word tally.
- `exit`: an optional `box` with the same coordinates as a target. Set a
  destination scene ID as `nextId`. Set an accessible name via `label` or
  localized `titles`. If a scene has no playable destination, its exit
  continues the scene rotation.

The catalog reads up to twelve authored scenes in manifest order. Each scene
needs six to sixteen distinct public words from the wordset. A target needs a
public isolation recording. Attached public recordings of type `introduction`
and `question` supply the additional audio. Where ZIPA is enabled for the
learner, authored targets can also use a public isolation recording with IPA
as a speech reference. The scene manifest supplies the roster for speech
recognition.

For the short replies, set the wordset's `ll_tools_busy_pictures_yes_word_id`
and `ll_tools_busy_pictures_no_word_id` term metadata to the IDs of the words
for “yes” and “no”. Their public isolation recordings supply the replies.
Use the full image as the coordinate reference and give each target and exit
an accessible touch area at phone widths. Confirm the scene count and media
links by opening Games in a signed-out browser after publishing.
