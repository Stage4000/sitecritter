# Homepage breakthrough scene

The public SiteCritter homepage uses the established white Critter in a new scene: rigid page tiles open into red geometric panels. The artwork supports “Hosting without the handcuffs”; it is decorative and does not show an actual customer site or a successful launch. The globe is absent. The original mascot remains attributed to @xAstridx; generating this scene does not establish new rights in that reference.

The built-in image generator produced a native **1536 × 1024 RGBA PNG** from the approved full-size [Builder scene](masters/sitecritter-builder-red-v2.png) as a style reference and the [canonical Critter](../../public/assets/sitecritter-guide-mascot.webp) as the character reference. The generated original is retained at `/home/ubuntu/.codex/generated_images/01a22df8-804b-7d62-9c6e-0c261ecad3f0/exec-51fc3393-9d42-42a4-9aed-cc326dabcd94.png`. PHP GD resized that source proportionally and encoded the responsive WebP copies at quality 95 with alpha preserved. No small image was enlarged to create the master.

| Asset | Dimensions | Bytes | SHA-256 |
| --- | ---: | ---: | --- |
| [PNG master](masters/sitecritter-breakthrough-red-v1.png) | 1536 × 1024 | 1,959,925 | `a4622ba1eb2c991f01854624ba78b2cf7b471da6f3dde5b28385e7245db6a7a9` |
| [WebP 512](../../public/assets/scenes/sitecritter-breakthrough-red-v1-512.webp) | 512 × 341 | 53,904 | `7974bec901f0850b038c8122e8f4bfb21c7fb6cae72307095bc7f1d1dfc9c626` |
| [WebP 1024](../../public/assets/scenes/sitecritter-breakthrough-red-v1-1024.webp) | 1024 × 683 | 139,270 | `9a54e651aa3dfb4046e028627cd16236417329ccc1fe015ed654ef216bd6ed1e` |
| [WebP 1536](../../public/assets/scenes/sitecritter-breakthrough-red-v1-1536.webp) | 1536 × 1024 | 260,848 | `8e733e5b3a3bdc0589363848f60883863289052bda74aaf4690a72b107b6a239` |

The scene is used only on SiteCritter's public homepage. The existing HTML copy, plan links, and signup path provide the actual information and actions. The image has empty alt text inside an `aria-hidden` figure; it does not announce a false service state. The source set and intrinsic dimensions reserve space and avoid fetching the full master on a narrow phone.

## Generation prompt

```text
Use case: ads-marketing
Asset type: SiteCritter public homepage hero illustration, a high-resolution transparent 3:2 scene that will sit beside real HTML headline and calls to action.
Input images: Image 1 is the approved full-size red scene/style reference; Image 2 is the canonical original Critter character reference. Create a NEW scene, preserving the same recognizable white, fluffy horned Critter with navy outline/large navy eyes, tiny flower at one ear, and the same polished dimensional illustration finish. The globe is only an old optional prop and must be absent.
Primary request: convey 'disrupting the industry' through a bold, energetic but friendly visual. Critter confidently steps through an opening in a rigid, monochrome grid of boxed web pages; those boxes peel apart into a fluid fan of red, white and navy geometric website panels and clean forward-moving ribbons. Give Critter a small red multi-purpose toolbox or creative instrument, not a globe or pencil. Show agency and a way forward, with the creature as the clear focal point and graphic motion around it. Make the forms visually striking and art directed, with depth, precise lighting, crisp edges, and strong asymmetrical composition; professional editorial product illustration quality matching reference Image 1.
Composition: landscape 3:2, full character visible, no cropped horns/paws/flower, useful negative space at upper right, all artwork contained inside frame, transparent outside the scene shapes. Designed to read at 320px and at desktop hero size.
Color palette: SiteCritter scarlet/red as primary accent, warm white Critter, deep navy outlines, pale neutral geometric pieces; compatible with light and dark UI.
Text: none. No letters, numbers, logo, watermark, website screenshots, browser chrome, call-to-action button, realistic human, globe, confetti, fire, or jagged broken glass. Avoid faux product UI and avoid implying a customer site is already published or live. Do not simply restage the reference design desk; create a genuinely new scene.
```
