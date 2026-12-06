<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;
final class GalleryCoverage
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-gallery-opening-title-plate"],[data-layout="section-gallery-central-reference-table"]){container-type:inline-size;container-name:gallery-coverage;--gallery-paper:#fff}
[data-builder-block]:is([data-layout="section-gallery-opening-title-plate"],[data-layout="section-gallery-central-reference-table"])[data-tone="tint"]{--gallery-paper:#edf5fa}
[data-builder-block]:is([data-layout="section-gallery-opening-title-plate"],[data-layout="section-gallery-central-reference-table"])[data-tone="dark"]{--gallery-paper:#152a36}
[data-builder-block]:is([data-layout="section-gallery-opening-title-plate"],[data-layout="section-gallery-central-reference-table"]) h2{overflow-wrap:anywhere;line-height:1.2}
[data-builder-block]:is([data-layout="section-gallery-opening-title-plate"],[data-layout="section-gallery-central-reference-table"]) .gallery-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:1.75rem 0 0;padding:0}
[data-builder-block]:is([data-layout="section-gallery-opening-title-plate"],[data-layout="section-gallery-central-reference-table"]) .gallery-card{display:block;width:auto;max-width:100%;min-width:0;margin:0;padding:0;align-self:center}
[data-builder-block]:is([data-layout="section-gallery-opening-title-plate"],[data-layout="section-gallery-central-reference-table"]) .gallery-card img{display:block;width:100%;height:auto;max-width:100%;aspect-ratio:auto;object-fit:contain;border-radius:0;box-shadow:none}
@container gallery-coverage (min-width:58em){
 [data-builder-block][data-layout="section-gallery-opening-title-plate"]>.shell{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:2rem}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"]>.shell>h2{grid-column:1/8;grid-row:1;align-self:end;justify-self:start;position:relative;z-index:1;margin:0 0 2rem;padding:1.5rem 1.75rem 1.5rem 0;max-width:22ch;font-size:clamp(2.1rem,4vw,3.2rem);background:var(--gallery-paper)}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-grid{display:contents}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:first-child{grid-column:3/-1;grid-row:1}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(2){grid-column:1/7;grid-row:2}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(3){grid-column:7/-1;grid-row:2}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(4){grid-column:1/7;grid-row:3}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(5){grid-column:7/-1;grid-row:3}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(6){grid-column:1/7;grid-row:4}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(even):last-child{grid-column:1/-1}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid:has(>.gallery-card:nth-child(2)){grid-template-columns:minmax(0,3fr) minmax(0,6fr) minmax(0,3fr);gap:1.5rem;align-items:center}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:first-child{grid-column:2;grid-row:1/4}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(2){grid-column:1;grid-row:1}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(3){grid-column:3;grid-row:1}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(4){grid-column:1;grid-row:2}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(5){grid-column:3;grid-row:2}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(6){grid-column:1;grid-row:3}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid:not(:has(>.gallery-card:nth-child(4)))>.gallery-card:first-child{grid-row:1}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(7){grid-column:7/-1;grid-row:4}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(8){grid-column:1/7;grid-row:5}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(9){grid-column:7/-1;grid-row:5}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(10){grid-column:1/7;grid-row:6}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(11){grid-column:7/-1;grid-row:6}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(12){grid-column:1/7;grid-row:7}
 [data-builder-block][data-layout="section-gallery-opening-title-plate"] .gallery-card:nth-child(even):last-child{grid-column:1/-1}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid:has(>.gallery-card:nth-child(7))>.gallery-card:nth-child(7){grid-column:2;grid-row:4/7}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid>.gallery-card:nth-child(8){grid-column:1;grid-row:4}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid>.gallery-card:nth-child(9){grid-column:3;grid-row:4}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid>.gallery-card:nth-child(10){grid-column:1;grid-row:5}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid>.gallery-card:nth-child(11){grid-column:3;grid-row:5}
 [data-builder-block][data-layout="section-gallery-central-reference-table"] .gallery-grid>.gallery-card:nth-child(12){grid-column:1;grid-row:6}
}
CSS;
    }
}
