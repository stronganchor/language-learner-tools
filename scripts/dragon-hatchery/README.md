# Dragon Hatchery

The private game starts from the Games page. The launcher in
`js/wordset-game-demos.js` supplies the bounded word list, recording pair
restrictions, media base URL and localized strings. Each word needs three
recalls. The accessible HTML picture button supplies the projection anchor
for its 3D nest on rotation or layout changes.

## Rebuild

Run from the plugin root with Blender 4.5 and the Chromium installation used
by `tests/e2e`.

```sh
blender -b --factory-startup --python-exit-code 1 -P scripts/dragon-hatchery/hatchery.py
node scripts/dragon-hatchery/previews.cjs
```

The editable file is saved at `test-results/dragon-hatchery/Dragon Hatchery.blend`.
Edit the keyframes in `animation.py` to change the choreography. Blender's
timeline markers identify five idle loops separated by the first crack,
the cap lifting, the hatchling springing free and the take-off. The exporter
samples the F-curves at 24 fps. Keep the 24, 30 and 36 frame transitions
in sync with the feedback delay in `js/dragon-hatchery.js`.
The deployed binary stores a length-prefixed JSON joint and motion table,
13-byte vertices (signed positions, normals, sRGB paint and palette index)
and 16-bit triangle indices. Three.js blends each idle loop into its next
action on a correct answer. Retain the separate, smooth unbroken egg until
the swap to the cap and five lower shell sections.

After rebuilding the cover and stills, run `node scripts/dragon-hatchery/motion.cjs`
with FFmpeg's `libwebp_anim` encoder on PATH to render the same animated rigs
for devices without WebGL 2. The script samples a two-second cycle for each
nest stage and a one-second wing cycle for flight. Use `--inspect` to preview
the first nest under `test-results/hatchery-motion/` without updating assets.
Each WebP is named by zero-based nest and stage, with stage 4 for flight.
Only the fallback loads these images. It uses `-motion.webp` loops by default
and stills when the player prefers reduced motion.

Exercise the round with `tests/e2e/specs/private-game-demos.spec.js`.
Check the animated desktop and phone layouts as well as reduced motion,
a blocked recording, wrong-answer replay and a close while loading.
