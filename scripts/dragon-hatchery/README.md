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
The deployed binary stores a length-prefixed JSON joint table, 13-byte
vertices (signed positions, normals, sRGB paint and palette index) and
16-bit triangle indices. The Three.js scene reuses the Blender joint pivots
for shell separation, the emerging face, independent wing beats and flight.

Regenerate the catalog cover and the static WebP fallback assets when the
mesh, lighting, poses or camera change. The fallback renders use the same
geometry and remain playable without WebGL 2. Each file is named by the
zero-based nest index and stage, with stage 4 reserved for the first flight.

Exercise the round with `tests/e2e/specs/private-game-demos.spec.js`.
Check the animated desktop and phone layouts as well as reduced motion,
a blocked recording, wrong-answer replay and a close while loading.
