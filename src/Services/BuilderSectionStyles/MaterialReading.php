<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Source-ordered paragraphs wrap around one complete central reference. */
final class MaterialReading
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block][data-layout="section-content-material-reference-reading"] { container-type:inline-size;container-name:material-reading;--reading-paper:#fff; }
[data-builder-block][data-layout="section-content-material-reference-reading"][data-tone="tint"] { --reading-paper:#edf5fa; }
[data-builder-block][data-layout="section-content-material-reference-reading"][data-tone="dark"] { --reading-paper:#152a36; }
[data-builder-block][data-layout="section-content-material-reference-reading"] > .shell.row { display:block;margin-inline:auto;margin-block:0;padding-inline:1.25rem;min-width:0; }
[data-builder-block][data-layout="section-content-material-reference-reading"] .builder-block-copy { width:100%;max-width:none;min-width:0;margin:0;padding:0; }
[data-builder-block][data-layout="section-content-material-reference-reading"] h2 { margin:0 0 1.5rem;max-width:34ch;line-height:1.25;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-content-material-reference-reading"] .hero-image { width:100%;max-width:40rem;margin:0 0 1.5rem;padding:0; }
[data-builder-block][data-layout="section-content-material-reference-reading"] .hero-image img { display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none; }
[data-builder-block][data-layout="section-content-material-reference-reading"] .content-copy { width:100%;max-width:none;margin:0;line-height:1.8;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-content-material-reference-reading"] .content-copy p { margin:0 0 1.25rem;orphans:3;widows:3; }
[data-builder-block][data-layout="section-content-material-reference-reading"] :is(.builder-reading-before,.builder-reading-after) { display:contents; }
@supports (shape-outside:circle(8rem at 100% 50%)) {
 @container material-reading (min-width:64em) {
  [data-builder-block][data-layout="section-content-material-reference-reading"] .builder-block-copy:has(>.hero-image):has(>.content-copy>.builder-reading-after) { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 2rem; }
  [data-builder-block][data-layout="section-content-material-reference-reading"] .builder-block-copy:has(>.hero-image):has(>.content-copy>.builder-reading-after) h2 { grid-column:1/-1;grid-row:1; }
  [data-builder-block][data-layout="section-content-material-reference-reading"] .builder-block-copy:has(>.content-copy>.builder-reading-after) > .hero-image { grid-column:1/-1;grid-row:2;align-self:start;justify-self:center;position:relative;z-index:1;box-sizing:border-box;width:14rem;height:14rem;max-width:100%;margin:2rem 0 0;padding:2rem;border:1px solid currentColor;border-radius:50%;background:var(--reading-paper); }
  [data-builder-block][data-layout="section-content-material-reference-reading"] .builder-block-copy:has(>.content-copy>.builder-reading-after) > .hero-image img { width:100%;height:100%;object-fit:contain; }
  [data-builder-block][data-layout="section-content-material-reference-reading"] .builder-block-copy:has(>.hero-image) > .content-copy:has(>.builder-reading-after) { display:contents; }
  [data-builder-block][data-layout="section-content-material-reference-reading"] .builder-block-copy:has(>.hero-image) .builder-reading-before { display:flow-root;grid-column:1;grid-row:2;min-width:0; }
  [data-builder-block][data-layout="section-content-material-reference-reading"] .builder-block-copy:has(>.hero-image) .builder-reading-after { display:flow-root;grid-column:2;grid-row:2;min-width:0; }
  [data-builder-block][data-layout="section-content-material-reference-reading"] .builder-block-copy:has(>.hero-image) .builder-reading-before::before { content:"";float:inline-end;width:8rem;height:18rem;margin:0 0 0 1rem;shape-outside:circle(8rem at 100% 50%); }
  [data-builder-block][data-layout="section-content-material-reference-reading"] .builder-block-copy:has(>.hero-image) .builder-reading-after::before { content:"";float:inline-start;width:8rem;height:18rem;margin:0 1rem 0 0;shape-outside:circle(8rem at 0 50%); }
 }
}
CSS;
    }
}
