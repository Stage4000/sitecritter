<?php

declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

final class ReadingPlates
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-content-workshop-picture-interlude"],[data-layout="section-content-room-brief-working-notes"]){container-type:inline-size;container-name:reading-plates}
[data-builder-block]:is([data-layout="section-content-workshop-picture-interlude"],[data-layout="section-content-room-brief-working-notes"]) > .shell.row{display:block;min-width:0;margin-inline:auto;margin-block:0;padding-inline:1.25rem}
[data-builder-block]:is([data-layout="section-content-workshop-picture-interlude"],[data-layout="section-content-room-brief-working-notes"]) .builder-block-copy{min-width:0;width:100%;max-width:none;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-content-workshop-picture-interlude"],[data-layout="section-content-room-brief-working-notes"]) h2{max-width:32ch;margin:0 0 1.5rem;line-height:1.25;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-content-workshop-picture-interlude"],[data-layout="section-content-room-brief-working-notes"]) .hero-image{width:100%;max-width:46rem;min-width:0;margin:0 0 1.5rem;padding:0}
[data-builder-block]:is([data-layout="section-content-workshop-picture-interlude"],[data-layout="section-content-room-brief-working-notes"]) .hero-image img{display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
[data-builder-block]:is([data-layout="section-content-workshop-picture-interlude"],[data-layout="section-content-room-brief-working-notes"]) .content-copy{max-width:none;line-height:1.8;margin:0;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-content-workshop-picture-interlude"],[data-layout="section-content-room-brief-working-notes"]) .content-copy p{margin:0 0 1.25rem;orphans:3;widows:3}
[data-builder-block]:is([data-layout="section-content-workshop-picture-interlude"],[data-layout="section-content-room-brief-working-notes"]) :is(.builder-reading-before,.builder-reading-after){display:contents}
@container reading-plates (min-width:60em){
 [data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(>.hero-image):has(.builder-reading-after){display:grid;grid-template-columns:minmax(0,1fr);gap:1.75rem}
 [data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(>.hero-image):has(.builder-reading-after)>h2{grid-row:1;margin:0}
 [data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(>.hero-image)>.content-copy:has(.builder-reading-after){display:contents}
 [data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(>.hero-image) .builder-reading-before{display:block;grid-row:2;max-width:66ch}
 [data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(.builder-reading-after)>.hero-image{grid-row:3;max-width:none;margin:0}
 [data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(>.hero-image) .builder-reading-after{display:block;grid-row:4;justify-self:end;width:100%;max-width:66ch}
 [data-builder-block][data-layout="section-content-room-brief-working-notes"] .builder-block-copy:has(>.hero-image):has(.builder-reading-after){display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1.5rem 3rem}
 [data-builder-block][data-layout="section-content-room-brief-working-notes"] .builder-block-copy:has(>.hero-image):has(.builder-reading-after)>h2{grid-column:1/-1;grid-row:1;margin:0}
 [data-builder-block][data-layout="section-content-room-brief-working-notes"] .builder-block-copy:has(>.hero-image)>.content-copy:has(.builder-reading-after){display:contents}
 [data-builder-block][data-layout="section-content-room-brief-working-notes"] .builder-block-copy:has(>.hero-image) .builder-reading-before{display:block;grid-column:1;grid-row:2}
 [data-builder-block][data-layout="section-content-room-brief-working-notes"] .builder-block-copy:has(.builder-reading-after)>.hero-image{grid-column:1;grid-row:3;max-width:none;align-self:start;margin:0}
 [data-builder-block][data-layout="section-content-room-brief-working-notes"] .builder-block-copy:has(>.hero-image) .builder-reading-after{display:flex;flex-direction:column;justify-content:space-between;gap:1.25rem;grid-column:2;grid-row:2/4;border-inline-start:1px solid currentColor;padding-inline-start:1.5rem}
 [data-builder-block][data-layout="section-content-room-brief-working-notes"] .builder-block-copy:has(>.hero-image) .builder-reading-after>p{margin:0;padding-block-start:1rem;border-block-start:1px solid currentColor}
}
/* Keep a single workshop note beside the image. Longer spreads keep their interlude. */
[data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(.hero-image):not(:has(.builder-reading-after)) h2{font-size:var(--sc-text-heading-size,clamp(1.85rem,4.5cqi,3.45rem));line-height:1.08;letter-spacing:-.038em;text-wrap:balance}
[data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(.hero-image):not(:has(.builder-reading-after)) .hero-image img{max-height:none;border-radius:0 0 min(4rem,12cqi);object-fit:cover}
@container reading-plates (min-width:48em) {
 [data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(>.hero-image):not(:has(.builder-reading-after)){display:grid;grid-template-columns:minmax(0,6fr) minmax(0,5fr);column-gap:clamp(2rem,5cqi,4.5rem);align-items:center}
 [data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:not(:has(.builder-reading-after))>.hero-image{grid-column:1;grid-row:1/3;margin:0}
 [data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(>.hero-image):not(:has(.builder-reading-after))>h2{grid-area:1/2;align-self:end}
 [data-builder-block][data-layout="section-content-workshop-picture-interlude"] .builder-block-copy:has(>.hero-image):not(:has(.builder-reading-after))>.content-copy{grid-area:2/2;align-self:start;line-height:1.7;max-width:45ch}
}
CSS;
    }
}
