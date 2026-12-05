<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

final class FacingContextSpreads
{
 public static function css(): string
 {
  return <<<'CSS'
[data-builder-block][data-layout="section-gallery-facing-context-spreads"] > .shell { container-type:inline-size;container-name:facing-contexts; }
[data-builder-block][data-layout="section-gallery-facing-context-spreads"] h2 { max-width:48ch;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-gallery-facing-context-spreads"] .gallery-grid { display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;margin:1.5rem 0 0;padding:0;min-width:0; }
[data-builder-block][data-layout="section-gallery-facing-context-spreads"] .gallery-card { min-width:0;max-width:100%;width:auto;margin:0;padding:0; }
[data-builder-block][data-layout="section-gallery-facing-context-spreads"] .gallery-card img { display:block;width:100%;max-width:100%;height:auto;aspect-ratio:auto;object-fit:contain;border-radius:0; }
[data-builder-block][data-layout="section-gallery-facing-context-spreads"] .gallery-grid:focus-visible { outline:3px solid var(--builder-ink);outline-offset:4px;scroll-snap-type:none; }
@container facing-contexts (min-width:48em) {
 [data-builder-block][data-layout="section-gallery-facing-context-spreads"] .gallery-grid:has(>.gallery-card:nth-child(2)) { display:flex;flex-wrap:nowrap;align-items:center;gap:1.5rem;overflow-x:auto;overflow-y:hidden;scroll-snap-type:x proximity;scroll-padding-inline:0;padding-block:1.25rem;border-block:1px solid currentColor; }
 [data-builder-block][data-layout="section-gallery-facing-context-spreads"] .gallery-grid > .gallery-card:nth-child(odd) { flex:0 0 calc(65% - .75rem);scroll-snap-align:start; }
 [data-builder-block][data-layout="section-gallery-facing-context-spreads"] .gallery-grid > .gallery-card:nth-child(even) { flex:0 0 calc(35% - .75rem); }
 [data-builder-block][data-layout="section-gallery-facing-context-spreads"] .gallery-grid > .gallery-card:last-child:nth-child(odd) { flex-basis:100%; }
 [data-builder-block][data-layout="section-gallery-facing-context-spreads"] .gallery-grid:has(>.gallery-card:nth-child(2)):focus-visible { scroll-snap-type:none; }
}
@media (prefers-reduced-motion:reduce) {
 [data-builder-block][data-layout="section-gallery-facing-context-spreads"] .gallery-grid:has(>.gallery-card:nth-child(2)) { scroll-snap-type:none; }
}
CSS;
 }
}
