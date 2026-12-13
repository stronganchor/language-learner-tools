# Hungry Monsters scene

Build from the plugin directory using Blender 4.5 and the browser installed
for `tests/e2e`. The picture argument is a local WebP lesson image for the
catalog card. Omit it to regenerate just the two fallback stills.

```sh
blender -b --factory-startup --python-exit-code 1 -P scripts/hungry-monsters/build.py
node scripts/hungry-monsters/previews.cjs path/to/lesson-picture.webp --inspect
```

Blender saves the editable models in `test-results/hungry-monsters/Hungry Monsters.blend`
and exports the indexed meshes and closed-jaw shape keys to
`media/hungry-monsters/meadow.bin`. The binary includes a length-prefixed JSON
index, fixed-point positions, normal vectors, occlusion-shaded vertex colors
and sparse mouth-pose changes. Geometry uses Blender Z-up coordinates.

`js/hungry-monsters-scene.js` places the models, drives the jaw from the
audio player's vowel timing, and projects the live mouth and tap regions
into CSS pixels. Keep the two WebGL-free stills and the normalized regions in
`fitStill` in `js/hungry-monsters.js` aligned with any camera changes.
The preview script prints the two projected rectangles and mouth centers.
With `--inspect`, it also writes expression and viewport samples to
`test-results/hungry-monsters/`.
