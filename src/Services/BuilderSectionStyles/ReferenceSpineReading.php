<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

final class ReferenceSpineReading
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block][data-layout="section-content-reference-spine-reading"]{container-type:inline-size;container-name:reference-spine}
[data-builder-block][data-layout="section-content-reference-spine-reading"]>.shell.row{display:block;min-width:0;margin-inline:auto;margin-block:0;padding-inline:1.25rem}
[data-builder-block][data-layout="section-content-reference-spine-reading"] .builder-block-copy{display:block;width:100%;max-width:none;min-width:0;margin:0;padding:0}
[data-builder-block][data-layout="section-content-reference-spine-reading"] h2{max-width:32ch;margin:0 0 1.5rem;line-height:1.35;overflow-wrap:anywhere}
[data-builder-block][data-layout="section-content-reference-spine-reading"] .hero-image{width:100%;max-width:34rem;margin:0 0 1.5rem;padding:0}
[data-builder-block][data-layout="section-content-reference-spine-reading"] .hero-image img{display:block;width:100%;max-width:100%;height:auto;object-fit:contain;border-radius:0;box-shadow:none}
[data-builder-block][data-layout="section-content-reference-spine-reading"] .content-copy{max-width:72ch;margin:0;line-height:1.85;overflow-wrap:anywhere}
[data-builder-block][data-layout="section-content-reference-spine-reading"] .content-copy p{margin:0 0 1.35rem;orphans:3;widows:3}
[data-builder-block][data-layout="section-content-reference-spine-reading"] :is(.builder-reading-before,.builder-reading-after){display:contents}
@container reference-spine (min-width:64em){
 [data-builder-block][data-layout="section-content-reference-spine-reading"] .builder-block-copy:has(>.hero-image):has(.builder-reading-after){display:grid;grid-template-columns:minmax(0,4fr) minmax(0,3fr) minmax(0,4fr);grid-template-rows:auto 1fr;gap:1.5rem 2rem;align-items:start}
 [data-builder-block][data-layout="section-content-reference-spine-reading"] .builder-block-copy:has(>.hero-image):has(.builder-reading-after)>h2{grid-column:2;grid-row:1;margin:0;font-size:1.25rem;line-height:1.5;padding-block-start:1rem;border-block-start:2px solid currentColor}
 [data-builder-block][data-layout="section-content-reference-spine-reading"] .builder-block-copy:has(>.hero-image):has(.builder-reading-after)>.hero-image{grid-column:2;grid-row:2;margin:0;align-self:start}
 [data-builder-block][data-layout="section-content-reference-spine-reading"] .builder-block-copy:has(>.hero-image):has(.builder-reading-after)>.content-copy{display:contents}
 [data-builder-block][data-layout="section-content-reference-spine-reading"] .builder-block-copy:has(>.hero-image) :is(.builder-reading-before,.builder-reading-after){display:block;grid-row:1/3;min-width:0;max-width:100%}
 [data-builder-block][data-layout="section-content-reference-spine-reading"] .builder-block-copy:has(>.hero-image) .builder-reading-before{grid-column:1}
 [data-builder-block][data-layout="section-content-reference-spine-reading"] .builder-block-copy:has(>.hero-image) .builder-reading-after{grid-column:3}
}
CSS;
    }
}
