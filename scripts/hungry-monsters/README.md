# Hungry Monsters scene

Build from the plugin directory using Blender 4.5 and the browser installed
for `tests/e2e`. Use the Bingöl Merkez apple photo (Say / Elma, word 4755,
attachment 106547) for the catalog card. Omit it to regenerate the fallback stills. Use
`node scripts/hungry-monsters/previews.cjs --pointing` to refresh only
the four pointing poses (two screen shapes and two speakers).

```sh
blender -b --factory-startup --python-exit-code 1 -P scripts/hungry-monsters/build.py
node scripts/hungry-monsters/previews.cjs path/to/4755-image.webp --inspect
```

Blender saves the editable models in `test-results/hungry-monsters/Hungry Monsters.blend`
and exports the indexed meshes and closed-jaw shape keys to
`media/hungry-monsters/meadow.bin`. The binary includes a length-prefixed JSON
index, fixed-point positions, normal vectors, occlusion-shaded vertex colors
and sparse mouth-pose changes. Geometry uses Blender Z-up coordinates.

`js/hungry-monsters-scene.js` places the models and projects each mouth
and tap region into CSS pixels. The matching monster extends its alternate
arm during `present` and `present-voice`. The arm aims at the supplied card
rectangle in viewport pixels. The `voice` and `present-voice` phases use playback
time and duration to hold a single vowel. The blue mouth rounds for `oh`.
Keep the lower lip, upper lip and mouth lining together at the start of
each skin mesh. The renderer uses the final keyed vertex of the lining
to keep rigid detail such as the moustache out of the lip movement.
The introduction after feeding has no speaking monster.
Keep the WebGL-free stills and the normalized regions in
`fitStill` in `js/hungry-monsters.js` aligned with any camera changes.
The preview script prints the two projected rectangles and mouth centers.
With `--inspect`, it also writes expression and viewport samples to
`test-results/hungry-monsters/`.
