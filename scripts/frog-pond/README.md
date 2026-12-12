# Frog Pond

On a wordset's Games page, use the Frog Pond card or append
`?ll_game=frog-pond`. The launcher borrows the Bubble Pop lesson permissions,
starter or learner pool, and caption-free pictures. It checks recording and
image conflicts before choosing the three pads. There is no score submission
or offline export. The round ends after six correct choices, or fewer if
the selected round or available word count is smaller.

The higher camera frames the round bank and all remaining rows. The three
large front pads are the only choices. Other rows advance into that position
as the frog moves. In `js/frog-pond-scene.js`, `slot` describes the six
projected rows and `frame` shares their positions with the answer buttons.
Regenerate the preview and static views whenever this framing changes.

The first prompt plays automatically when allowed by the browser. The yellow
speaker repeats the prompt. The music button mutes effects independently.
Where lesson text is visible, the circular arrows switch between listening,
matching a picture to a word and matching a word to a picture. A missed pad
splashes and becomes unavailable until the next prompt. Number keys 1–3
also select pads. Escape closes the activity.

## Rebuilding assets

Run from the plugin directory. Blender 4.5 builds the character and props
from editable meshes. The assembled scene is saved under
`test-results/frog/Frog Pond.blend`. The deployed `pond.bin` contains a
length-prefixed JSON index, interleaved 12-byte vertices and 16-bit indices.
The scene module applies joint transforms and draws the water, shores,
jump, landing and final celebration. The same camera projects the hit areas.
The static views support devices without WebGL.

```sh
blender -b --factory-startup --python-exit-code 1 -P scripts/frog-pond/pond.py
node scripts/frog-pond/previews.cjs
python scripts/frog-pond/sounds.py
```

The preview builder uses the Playwright Chromium installation from
`tests/e2e`. Sound synthesis requires NumPy, SciPy and FFmpeg.
Test with `WordsetGamesTest`, `frog-pond.spec.js` and the Frog Pond
cases in `wordset-games-space-shooter.spec.js`. Check portrait and landscape
with a real WebGL context as well as the reduced-motion path.
