# Frog Pond

On a wordset's Games page, use the Frog Pond card or append
`?ll_game=frog-pond`. The launcher borrows the Bubble Pop lesson permissions,
starter or learner pool, and caption-free pictures. It checks recording and
image conflicts before choosing the three pads. There is no score submission
or offline export. The round ends after six correct choices, or fewer if
the selected round or available word count is smaller.

The camera follows the frog through a fixed circular pond. The three large
front pads are the only choices. The next rows come into view as the camera
advances. In `js/frog-pond-scene.js`, `frame` projects all pads and computes
the frog's flight. The same leaf heights animate the images and words
inside stationary HTML buttons. A single immersion curve drives each
departing leaf, its picture or word, and its ripples. During a leap the
pond draws behind the choices and the frog draws in front of them. The water samples a low-resolution
reflected view of the same Blender meshes. Regenerate the preview and
static views whenever this framing or the water changes.

The first prompt plays automatically when allowed by the browser. The yellow
speaker repeats the prompt. The music button mutes effects independently.
Where lesson text is visible, the circular arrows switch between listening,
matching a picture to a word and matching a word to a picture. A missed pad
sinks for every player. The family profile controls how many mistakes
end the crossing. Ages 0–4 can retry indefinitely, ages 5–9 lose on the
second miss, and everyone else loses on the first. A fatal miss sends
the frog onto the sinking pad. For ages 10+, adults and guests, the
other wrong pad sinks too. The correct answer stays visible until replay.
Listening mode repeats the recording. Replaying resets the mistake count.
Number keys 1–3 also select pads. Escape closes the activity.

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
