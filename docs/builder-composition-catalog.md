# Structured compositions in the shared Builder catalog

This batch adds **85 original compositions** on top of the 21 previously verified designs. A composition inserts a single editable structured block, not a page template. All use the same picker, normal editor, page outline and existing site styles. An industry kit is sample content for discovery only: it does not gate availability or determine layout uniqueness.

- The catalog generator assigns stable IDs from the ordered Bootstrap spans of each desktop row. Row signatures are unique across industries and content. We do not add mirrored ratios, recolors or rewritten copy as different compositions.
- Each diagram shows those rows before insertion. Only the visible picker window mounts cards.
- Desktop uses scoped local Bootstrap grid rules; phones use reading-order stacks. Existing blocks on the same page are unchanged. If a composition is edited down to fewer items, items stack instead of leaving holes.
- Draft and checked public output use the same renderer, and clients edit the same existing card/process/fact/feature/FAQ fields. There is no raw customer CSS and no external grid asset.

Update the generator and regenerate locally: `node bin/build-builder-compositions.mjs > config/builder-compositions.json`. Keep layout IDs stable. The browser test verifies actual rectangles for **all 85** designs in checked-release HTML at phone and desktop widths, cross-type refusal and deterministic regeneration. Later inventory should count only layouts with genuinely different tested footprints and independent editorial usefulness.
