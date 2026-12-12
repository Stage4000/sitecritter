# Statistics guide scene

This is a candidate contextual scene for the SiteCritter Statistics **collection not connected** state. It does not depict actual website traffic. The page's text remains the source of truth, and the image has empty alternative text.

## Source and use

- Reference: existing `public/assets/scenes/sitecritter-guide-red-v2-1536.webp` mascot art in this repository. No external design or stock asset was used.
- Creation: built-in imagegen edit, then a background-extraction edit of that result. Preserve the same white furry mascot, face, horns, navy outline and red/cream palette; replace the map and compass with an unlabeled chart easel. The chart contains no values, labels or claim of growth.
- Final edit prompt: “Remove the entire dark gray/black/red smoky background and floor/backdrop completely, producing genuine transparent alpha everywhere outside the mascot and easel. Preserve the white furry mascot, face, horns, pose, exact line quality, and the red cream chart easel with unlabeled chart exactly as they are. Keep their natural small grounding shadows only if those shadows also fade into transparency. Do not add a new background, gradient, halo, words, numbers, logo, globe, map, or other props.”
- Source artwork: `sitecritter-statistics-guide-source-v1.png`, 1536 × 1024 RGBA, SHA-256 `4a5d0e535aa42f6c38142afdea9b62cca012863c484774213aca85567c2978c3`.
- Local exports: `public/assets/scenes/sitecritter-statistics-guide-v1-{512,1024,1536}.webp` at quality 92, preserving alpha. They are 40, 99 and 178 KiB respectively. The smallest usable file is selected through `srcset`; explicit dimensions prevent layout shift.

The artwork is shown only while the report state is `unavailable`. Saved or finalized figures omit it. It is not added to customer-owned public websites. Visual identity and wider scene-kit approval remain on the brand card; this implementation is a review candidate, not a claim of owner sign-off.
