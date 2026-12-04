# Pulse demonstration media

Artwork for the demonstration layouts (`common/layouts/demo_*.yaml`) only. Everything here was made
for this theme: no photographs, footage, brands or third-party assets.

- `*.svg` (avatars, banners, categories): abstract gradients.
- `media/*.jpg`, `media/*.mp4`: procedurally drawn scenes (synthwave road, platformer, music
  visualiser, space, generative painting, top-down arena, vertical loops) rendered and recorded in
  headless Chromium by `bin/builder/pulse/generate-demo-media.mjs`. Videos are short, silent H.264 MP4
  loops (about 3 MB in total) used by the featured player and the card hover previews.

Production layouts and outlines never reference these files; delete the folder and the demo layouts
if a site does not need the demonstrations.
