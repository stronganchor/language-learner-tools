# Busy Pictures

Busy Pictures appears in a wordset's Games catalog when it has at least one
usable authored scene. Tap an object to play its isolation recording. With
on-device ZIPA available for the wordset and learner, opening the microphone
lets the learner name any object in the current scene. A match highlights the
object and plays the same recording. The learner chooses when to download the
model, which is shared with Word Stack.

Each launch selects a scene from the current rotation, preferring the most
learned words and breaking ties randomly. The browser remembers the rotation
for the wordset and learner. Guests get the same scene coverage with random
ordering. The learner can also browse the scenes directly.

## Authoring

Store the list of scenes in the wordset's
`ll_tools_busy_pictures_scenes_v1` term metadata. Each scene contains these
fields:

- `id`: a unique stable slug
- `titles`: titles keyed by interface language, with `en` as the fallback
- `image_id`: the ID of a publicly viewable image attachment
- `targets`: entries with `word_id` and `box`. Use percentages of the full
  image as `[left, top, width, height]`, measured from its top-left corner.

The catalog accepts up to six scenes, each with six to twelve distinct public
words from the wordset. A target needs a public isolation recording. Use the
full image as the coordinate reference and give every target an accessible
touch area at phone widths. Confirm the prepared scene count and media links by
opening Games in a signed-out browser after publishing.
