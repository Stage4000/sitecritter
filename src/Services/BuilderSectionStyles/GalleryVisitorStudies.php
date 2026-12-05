<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Complete public illustrations; presentation never changes media admission or typed content. */
final class GalleryVisitorStudies
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-gallery-expanding-scene-sequence"],[data-layout="section-gallery-equal-proof-sheet"],[data-layout="section-gallery-chapter-break-essay"]){container-type:inline-size;container-name:visitor-gallery;--visitor-mat:#f1f3ef;--visitor-rule:#c6d0cf}
[data-builder-block]:is([data-layout="section-gallery-expanding-scene-sequence"],[data-layout="section-gallery-equal-proof-sheet"],[data-layout="section-gallery-chapter-break-essay"])[data-tone="tint"]{--visitor-mat:#e1edf4;--visitor-rule:#b7cbd7}
[data-builder-block]:is([data-layout="section-gallery-expanding-scene-sequence"],[data-layout="section-gallery-equal-proof-sheet"],[data-layout="section-gallery-chapter-break-essay"])[data-tone="dark"]{--visitor-mat:#203b49;--visitor-rule:#56717e}
[data-builder-block]:is([data-layout="section-gallery-expanding-scene-sequence"],[data-layout="section-gallery-equal-proof-sheet"],[data-layout="section-gallery-chapter-break-essay"])>.shell{padding-inline:20px;min-width:0}
[data-builder-block]:is([data-layout="section-gallery-expanding-scene-sequence"],[data-layout="section-gallery-equal-proof-sheet"],[data-layout="section-gallery-chapter-break-essay"]) h2{max-width:24ch;margin:0 0 2rem;font-size:clamp(1.75rem,4.1vw,3.5rem);line-height:1.1;letter-spacing:-.035em;overflow-wrap:normal;word-break:normal}
[data-builder-block]:is([data-layout="section-gallery-expanding-scene-sequence"],[data-layout="section-gallery-equal-proof-sheet"],[data-layout="section-gallery-chapter-break-essay"]) .gallery-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-gallery-expanding-scene-sequence"],[data-layout="section-gallery-equal-proof-sheet"],[data-layout="section-gallery-chapter-break-essay"]) .gallery-card{display:block;min-width:0;width:auto;max-width:100%;margin:0;padding:0;border:0;border-radius:0}
[data-builder-block]:is([data-layout="section-gallery-expanding-scene-sequence"],[data-layout="section-gallery-equal-proof-sheet"],[data-layout="section-gallery-chapter-break-essay"]) .gallery-card img{display:block;width:100%;max-width:100%;height:auto;aspect-ratio:auto;object-fit:contain;border-radius:0;box-shadow:none}
/* Expanding complete measures share a baseline; the small studies are the entrance. */
[data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] h2::before{content:"";display:block;width:3rem;height:.3rem;background:var(--accent);margin-block-end:1.3rem}
[data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] .gallery-grid{align-items:end;padding-block-end:1.5rem;border-block-end:2px solid var(--builder-ink)}
[data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] .gallery-card{background:var(--visitor-mat);padding:12px;border-block-end:3px solid var(--accent)}
/* The continuous proof sheet gives every source the same image stage and mat. */
[data-builder-block][data-layout="section-gallery-equal-proof-sheet"] .gallery-grid{gap:1px;background:var(--visitor-rule);padding:1px;border-block-start:5px solid var(--accent)}
[data-builder-block][data-layout="section-gallery-equal-proof-sheet"] .gallery-card{display:flex;align-items:center;justify-content:center;min-height:0;padding:16px;background:var(--visitor-mat)}
[data-builder-block][data-layout="section-gallery-equal-proof-sheet"] .gallery-card img{aspect-ratio:3/2;object-fit:contain}
/* The actual heading is the chapter break; no image is covered by its title. */
[data-builder-block][data-layout="section-gallery-chapter-break-essay"] h2{max-width:none;padding-block:1.4rem;border-block:1px solid var(--visitor-rule);border-inline-start:5px solid var(--accent);padding-inline-start:16px}
[data-builder-block][data-layout="section-gallery-chapter-break-essay"] .gallery-card{padding:12px;background:var(--visitor-mat)}
@container visitor-gallery (min-width:36em){
 [data-builder-block][data-layout="section-gallery-equal-proof-sheet"] .gallery-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
 [data-builder-block][data-layout="section-gallery-equal-proof-sheet"] .gallery-card{padding:24px}
}
@container visitor-gallery (min-width:58em){
 [data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] .gallery-grid{grid-template-columns:repeat(12,minmax(0,1fr));gap:1.5rem;padding-block:2rem;border-block-start:1px solid var(--visitor-rule)}
 [data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] .gallery-card:nth-child(3n+1){grid-column:span 3}
 [data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] .gallery-card:nth-child(3n+2){grid-column:span 4}
 [data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] .gallery-card:nth-child(3n){grid-column:span 5}
 [data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] .gallery-card:only-child{grid-column:1/-1;max-width:52rem;justify-self:center}
 [data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] .gallery-card:nth-child(3n+1):last-child:not(:only-child){grid-column:span 12}
 [data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] .gallery-card:nth-last-child(2):nth-child(3n+1){grid-column:span 5}
 [data-builder-block][data-layout="section-gallery-expanding-scene-sequence"] .gallery-card:nth-child(3n+2):last-child{grid-column:span 7}
 [data-builder-block][data-layout="section-gallery-equal-proof-sheet"] .gallery-grid{grid-template-columns:repeat(3,minmax(0,1fr))}
 [data-builder-block][data-layout="section-gallery-equal-proof-sheet"] .gallery-card{padding:28px}
 [data-builder-block][data-layout="section-gallery-equal-proof-sheet"] .gallery-card:only-child{grid-column:1/-1}
 [data-builder-block][data-layout="section-gallery-equal-proof-sheet"] .gallery-card:only-child img{max-width:52rem}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"]>.shell:has(.gallery-card:nth-child(2)){display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:1.5rem}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"]>.shell:has(.gallery-card:nth-child(2))>h2{grid-column:1/-1;grid-row:2;max-width:none;margin:1rem 0;padding:1.5rem 0;text-align:center;border-inline-start:0;border-block-start:4px solid var(--accent);font-size:clamp(2rem,4.1vw,3.5rem)}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"]>.shell:has(.gallery-card:nth-child(2))>.gallery-grid{display:contents}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"] .gallery-card:nth-child(1){grid-column:1/7;grid-row:1}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"] .gallery-card:nth-child(2){grid-column:7/-1;grid-row:1}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"] .gallery-card:nth-child(n+3){grid-column:span 4}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"] .gallery-card:nth-child(3n+3):last-child{grid-column:5/span 4}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"] .gallery-card:nth-last-child(2):nth-child(3n+3){grid-column:3/span 4}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"] .gallery-card:nth-child(3n+4):last-child{grid-column:7/span 4}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"] .gallery-card:nth-child(-n+2){padding:0}
 [data-builder-block][data-layout="section-gallery-chapter-break-essay"] .gallery-card:only-child{grid-column:auto;grid-row:auto}
}
CSS;
    }
}
