<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** One continuous, narrowing passage keeps the same complete reference beside it. */
final class ReferenceCompanion
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block][data-layout="section-content-reference-companion"]{container-type:inline-size}
[data-builder-block][data-layout="section-content-reference-companion"] > .shell.row{display:block;max-width:72rem;min-width:0;margin-inline:auto;margin-block:0;padding-inline:1.25rem}
[data-builder-block][data-layout="section-content-reference-companion"] .builder-block-copy{display:flow-root;width:100%;max-width:none;min-width:0;margin:0;padding:0}
[data-builder-block][data-layout="section-content-reference-companion"] h2{max-width:40ch;margin:0 0 1.5rem;padding:0;font-size:clamp(1.4rem,2.8vw,2.3rem);line-height:1.25;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block][data-layout="section-content-reference-companion"] .hero-image{display:block;width:100%;max-width:40rem;min-width:0;margin:0 0 1.5rem;padding:0}
[data-builder-block][data-layout="section-content-reference-companion"] .hero-image img{display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
[data-builder-block][data-layout="section-content-reference-companion"] .content-copy{display:block;width:100%;max-width:76ch;min-width:0;margin:0;padding:0;font-size:1rem;line-height:1.85;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block][data-layout="section-content-reference-companion"] .content-copy p{margin:0 0 1.15rem;orphans:3;widows:3}
[data-builder-block][data-layout="section-content-reference-companion"] .content-copy>.builder-reading-after>p:last-child{margin-block-end:0}
[data-builder-block][data-layout="section-content-reference-companion"] :is(.builder-reading-before,.builder-reading-after){display:contents}
@media(prefers-reduced-motion:no-preference) and (min-height:36rem){
 @container(min-width:64em){
  [data-builder-block][data-layout="section-content-reference-companion"] .builder-block-copy:has(>.hero-image):has(>.content-copy>.builder-reading-after){display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:1.5rem 2.5rem;align-items:start}
  [data-builder-block][data-layout="section-content-reference-companion"] .builder-block-copy:has(>.hero-image):has(>.content-copy>.builder-reading-after) h2{grid-column:1/-1;grid-row:1;margin-block-end:0}
  [data-builder-block][data-layout="section-content-reference-companion"] .builder-block-copy:has(>.hero-image):has(>.content-copy>.builder-reading-after) > .hero-image{grid-column:1;grid-row:2/4;position:sticky;inset-block-start:1.25rem;align-self:start;width:100%;max-width:22rem;margin:0;padding:.6rem;border:1px solid currentColor}
  [data-builder-block][data-layout="section-content-reference-companion"] .builder-block-copy:has(>.hero-image) > .content-copy:has(>.builder-reading-after){display:contents}
  [data-builder-block][data-layout="section-content-reference-companion"] .builder-block-copy:has(>.hero-image) .builder-reading-before{display:block;grid-column:2;grid-row:2;min-width:0;width:100%;max-width:70ch;justify-self:start}
  [data-builder-block][data-layout="section-content-reference-companion"] .builder-block-copy:has(>.hero-image) .builder-reading-before>p:last-child{margin-block-end:0}
  [data-builder-block][data-layout="section-content-reference-companion"] .builder-block-copy:has(>.hero-image) .builder-reading-after{display:block;grid-column:2;grid-row:3;min-width:0;width:100%;max-width:48ch;justify-self:end}
 }
}
CSS;
    }
}
