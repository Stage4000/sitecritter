<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

final class VisitorEditorialEditions
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-content-cut-corner-letter"],[data-layout="section-content-studio-three-zone-article"],[data-layout="section-content-photo-led-occasion-article"],[data-layout="section-gallery-asymmetric-stay-lookbook"],[data-layout="section-gallery-editorial-cover-spread"]){container-type:inline-size;container-name:visitor-editorial;--editorial-paper:#fff;--editorial-soft:#f1f3ee;--editorial-rule:#c4ceca}
[data-builder-block]:is([data-layout="section-content-cut-corner-letter"],[data-layout="section-content-studio-three-zone-article"],[data-layout="section-content-photo-led-occasion-article"],[data-layout="section-gallery-asymmetric-stay-lookbook"],[data-layout="section-gallery-editorial-cover-spread"])[data-tone="tint"]{--editorial-paper:#edf5fa;--editorial-soft:#e0edf3;--editorial-rule:#b0c6d3}
[data-builder-block]:is([data-layout="section-content-cut-corner-letter"],[data-layout="section-content-studio-three-zone-article"],[data-layout="section-content-photo-led-occasion-article"],[data-layout="section-gallery-asymmetric-stay-lookbook"],[data-layout="section-gallery-editorial-cover-spread"])[data-tone="dark"]{--editorial-paper:#152a36;--editorial-soft:#203b49;--editorial-rule:#53727e}
[data-builder-block]:is([data-layout="section-content-cut-corner-letter"],[data-layout="section-content-studio-three-zone-article"],[data-layout="section-content-photo-led-occasion-article"],[data-layout="section-gallery-asymmetric-stay-lookbook"],[data-layout="section-gallery-editorial-cover-spread"])>.shell{display:block;min-width:0;margin-inline:auto;padding-inline:20px}
[data-builder-block]:is([data-layout="section-content-cut-corner-letter"],[data-layout="section-content-studio-three-zone-article"],[data-layout="section-content-photo-led-occasion-article"],[data-layout="section-gallery-asymmetric-stay-lookbook"],[data-layout="section-gallery-editorial-cover-spread"]) h2{max-width:23ch;margin:0 0 2rem;font-size:clamp(1.55rem,4vw,3.5rem);font-weight:750;line-height:1.08;letter-spacing:-.04em;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block]:is([data-layout="section-content-cut-corner-letter"],[data-layout="section-content-studio-three-zone-article"],[data-layout="section-content-photo-led-occasion-article"]) .builder-block-copy{display:flow-root;width:100%;max-width:none;min-width:0;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-content-cut-corner-letter"],[data-layout="section-content-studio-three-zone-article"],[data-layout="section-content-photo-led-occasion-article"]) .hero-image{width:100%;max-width:44rem;min-width:0;margin:0 0 1.5rem;padding:0}
[data-builder-block]:is([data-layout="section-content-cut-corner-letter"],[data-layout="section-content-studio-three-zone-article"],[data-layout="section-content-photo-led-occasion-article"]) .hero-image img{display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
[data-builder-block]:is([data-layout="section-content-cut-corner-letter"],[data-layout="section-content-studio-three-zone-article"],[data-layout="section-content-photo-led-occasion-article"]) .content-copy{width:auto;max-width:none;min-width:0;margin:0;font-size:1rem;line-height:1.85;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block]:is([data-layout="section-content-cut-corner-letter"],[data-layout="section-content-studio-three-zone-article"],[data-layout="section-content-photo-led-occasion-article"]) .content-copy p{margin:0 0 1.35rem;orphans:3;widows:3}
[data-builder-block][data-layout="section-content-cut-corner-letter"] .builder-block-copy{position:relative;padding:20px;border:1px solid var(--editorial-rule);border-block-start:5px solid var(--accent);background:var(--editorial-soft)}
[data-builder-block][data-layout="section-content-cut-corner-letter"] .builder-block-copy::after{content:"";position:absolute;inset:0 0 auto auto;width:2.25rem;height:2.25rem;background:var(--accent);clip-path:polygon(0 0,100% 0,100% 100%);pointer-events:none}
[data-builder-block][data-layout="section-content-cut-corner-letter"] h2{padding-inline-end:12px}
[data-builder-block][data-layout="section-content-cut-corner-letter"] :is(.builder-reading-before,.builder-reading-after){display:contents}
[data-builder-block][data-layout="section-content-cut-corner-letter"] .hero-image{padding:10px;background:var(--editorial-paper);border:1px solid var(--editorial-rule)}
[data-builder-block][data-layout="section-content-studio-three-zone-article"] h2::before{content:"";display:block;width:3rem;height:.35rem;margin-block-end:1.3rem;background:var(--accent)}
[data-builder-block][data-layout="section-content-studio-three-zone-article"] .hero-image{position:relative;padding:16px;background:var(--editorial-soft);border-radius:40% 40% 0 0}
[data-builder-block][data-layout="section-content-photo-led-occasion-article"] h2{padding-block-start:1.25rem;border-block-start:4px solid var(--accent)}
[data-builder-block][data-layout="section-content-photo-led-occasion-article"] .hero-image{padding:12px;background:var(--editorial-soft)}
[data-builder-block][data-layout="section-content-photo-led-occasion-article"] .builder-reading-after{margin-block-start:1.5rem;padding-block-start:1.5rem;border-block-start:1px solid var(--editorial-rule)}
[data-builder-block]:is([data-layout="section-gallery-asymmetric-stay-lookbook"],[data-layout="section-gallery-editorial-cover-spread"]) .gallery-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:1.75rem;min-width:0;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-gallery-asymmetric-stay-lookbook"],[data-layout="section-gallery-editorial-cover-spread"]) .gallery-card{display:block;min-width:0;width:auto;max-width:100%;margin:0;padding:0;border:0;border-radius:0}
[data-builder-block]:is([data-layout="section-gallery-asymmetric-stay-lookbook"],[data-layout="section-gallery-editorial-cover-spread"]) .gallery-card img{display:block;width:100%;max-width:100%;height:auto;aspect-ratio:auto;object-fit:contain;border-radius:0;box-shadow:none}
[data-builder-block][data-layout="section-gallery-asymmetric-stay-lookbook"] h2{padding-block-end:1.5rem;border-block-end:1px solid var(--editorial-rule)}
[data-builder-block][data-layout="section-gallery-asymmetric-stay-lookbook"] .gallery-card{padding:10px;background:var(--editorial-soft);border-block-end:3px solid var(--accent)}
[data-builder-block][data-layout="section-gallery-editorial-cover-spread"] h2::before{content:"";display:block;width:2.5rem;height:.35rem;margin-block-end:1.3rem;background:var(--accent)}
[data-builder-block][data-layout="section-gallery-editorial-cover-spread"] .gallery-card{padding:10px;background:var(--editorial-soft)}
@container visitor-editorial (min-width:58em){
 [data-builder-block][data-layout="section-content-cut-corner-letter"] .builder-block-copy{max-width:67rem;margin-inline:auto;padding:3rem 3.5rem;background:var(--editorial-soft)}
 [data-builder-block][data-layout="section-content-cut-corner-letter"] h2{max-width:20ch;margin-block-end:2rem;font-size:clamp(2.2rem,4vw,3.4rem)}
 [data-builder-block][data-layout="section-content-cut-corner-letter"] .hero-image{float:inline-end;max-width:none;width:32%;margin:.25rem 0 1.25rem 2rem;transform:rotate(3deg)}
 [data-builder-block][data-layout="section-content-studio-three-zone-article"] .builder-block-copy:has(>.hero-image){display:grid;grid-template-columns:minmax(0,3fr) minmax(0,5fr) minmax(0,4fr);gap:2rem;align-items:center}
 [data-builder-block][data-layout="section-content-studio-three-zone-article"] .builder-block-copy:has(>.hero-image)>h2{grid-column:1;grid-row:1;max-width:none;margin:0;font-size:clamp(2rem,3.5vw,3rem)}
 [data-builder-block][data-layout="section-content-studio-three-zone-article"] .builder-block-copy>.hero-image{grid-column:2;grid-row:1;max-width:none;margin:0;padding:2rem 1rem}
 [data-builder-block][data-layout="section-content-studio-three-zone-article"] .builder-block-copy:has(>.hero-image)>.content-copy{grid-column:3;grid-row:1;max-width:none;padding-inline-start:1.5rem;border-inline-start:1px solid var(--editorial-rule)}
 [data-builder-block][data-layout="section-content-photo-led-occasion-article"] .builder-block-copy:has(>.hero-image){display:grid;grid-template-columns:repeat(12,minmax(0,1fr));column-gap:2rem;row-gap:2.5rem;align-items:center}
 [data-builder-block][data-layout="section-content-photo-led-occasion-article"] .builder-block-copy:has(>.hero-image)>h2{grid-column:8/-1;grid-row:1;max-width:none;margin:0;padding-block:1.5rem;font-size:clamp(2.5rem,4.3vw,3.8rem)}
 [data-builder-block][data-layout="section-content-photo-led-occasion-article"] .builder-block-copy>.hero-image{grid-column:1/8;grid-row:1;max-width:none;margin:0;padding:18px}
 [data-builder-block][data-layout="section-content-photo-led-occasion-article"] .builder-block-copy>.content-copy{grid-column:1/-1;grid-row:2}
 [data-builder-block][data-layout="section-content-photo-led-occasion-article"] .content-copy:has(>.builder-reading-after){display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:3rem}
 [data-builder-block][data-layout="section-content-photo-led-occasion-article"] .builder-reading-after{margin:0;padding:0 0 0 2rem;border-block-start:0;border-inline-start:1px solid var(--editorial-rule)}
 [data-builder-block][data-layout="section-gallery-asymmetric-stay-lookbook"] .gallery-grid{grid-template-columns:repeat(12,minmax(0,1fr));gap:2.5rem 1.5rem;align-items:end}
 [data-builder-block][data-layout="section-gallery-asymmetric-stay-lookbook"] .gallery-card:nth-child(4n+1){grid-column:1/8;align-self:start}
 [data-builder-block][data-layout="section-gallery-asymmetric-stay-lookbook"] .gallery-card:nth-child(4n+2){grid-column:9/-1;align-self:end}
 [data-builder-block][data-layout="section-gallery-asymmetric-stay-lookbook"] .gallery-card:nth-child(4n+3){grid-column:2/6;align-self:start}
 [data-builder-block][data-layout="section-gallery-asymmetric-stay-lookbook"] .gallery-card:nth-child(4n){grid-column:7/-1;align-self:start}
 [data-builder-block][data-layout="section-gallery-asymmetric-stay-lookbook"] .gallery-card:only-child{grid-column:1/-1;max-width:56rem;justify-self:center}
 [data-builder-block][data-layout="section-gallery-editorial-cover-spread"]>.shell:has(.gallery-card){display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:2rem;align-items:center}
 [data-builder-block][data-layout="section-gallery-editorial-cover-spread"]>.shell:has(.gallery-card)>h2{grid-column:1/6;grid-row:1;max-width:none;margin:0;padding-inline-end:1rem;font-size:clamp(2.75rem,5vw,4.75rem);font-weight:800;line-height:1.03;letter-spacing:-.05em}
 [data-builder-block][data-layout="section-gallery-editorial-cover-spread"] .gallery-grid{display:contents}
 [data-builder-block][data-layout="section-gallery-editorial-cover-spread"] .gallery-card:first-child{grid-column:6/-1;grid-row:1;padding:18px;border-inline-end:4px solid var(--accent)}
 [data-builder-block][data-layout="section-gallery-editorial-cover-spread"] .gallery-card:nth-child(n+2){grid-column:span 4;align-self:start}
}
@container visitor-editorial (max-width:22em){
 [data-builder-block][data-layout="section-content-cut-corner-letter"] .builder-block-copy{padding:16px 12px}
 [data-builder-block][data-layout="section-content-cut-corner-letter"] h2{font-size:clamp(1rem,8cqi,1.6rem);max-width:none}
 [data-builder-block][data-layout="section-content-cut-corner-letter"] .hero-image{padding:6px}
}
CSS;
    }
}
