# Busy Pictures

Busy Pictures appears in a wordset's Games catalog when it has at least one
usable authored scene. Object taps alternate between the isolation recording
and the introduction when both are available. A question can play after the
learner pauses, followed by the answer and introduction. With on-device ZIPA
available, the learner can enable the microphone and hold an object to say its
word. A match highlights the object and plays the answer and introduction. The
learner chooses when to download the model, which is shared with Word Stack.

Each launch selects a scene from the current rotation, preferring the most
learned words and breaking ties randomly. The browser remembers the rotation
for the wordset and learner. Guests get the same scene coverage with random
ordering. An authored exit in the picture can link directly to another scene.

## Authoring

Store the list of scenes in the wordset's
`ll_tools_busy_pictures_scenes_v1` term metadata. Each scene contains these
fields:

- `id`: a unique stable slug
- `titles`: titles keyed by interface language, with `en` as the fallback
- `image_id`: the ID of a publicly viewable image attachment
- `targets`: entries with `word_id` and `box`. Use percentages of the full
  image as `[left, top, width, height]`, measured from its top-left corner.
- `exit`: an optional `box` with the same coordinates as a target. Set a
  destination scene ID as `nextId`. Set an accessible name via `label` or
  localized `titles`. If a scene has no playable destination, its exit
  continues the scene rotation.

The catalog accepts up to six scenes, each with six to twelve distinct public
words from the wordset. A target needs a public isolation recording. Attached
public recordings of type `introduction` and `question` supply the additional
audio. Set the wordset's `ll_tools_busy_pictures_yes_word_id` term metadata to
the same wordset's word for “yes” to use its public isolation recording in
responses. Use the full image as the coordinate reference and give each target
and exit an accessible touch area at phone widths. Confirm the scene count and
media links by opening Games in a signed-out browser after publishing.
