<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Native enquiries and intact reference images, composed as complete reading structures. */
final class InvitationReferenceStructures
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-cta-action-masthead"],[data-layout="section-gallery-reference-canopy"],[data-layout="section-gallery-persistent-comparator"]){--ir-paper:#f6f2e9;--ir-ink:#203b45;--ir-muted:#4c5e62;--ir-line:#afbfbd;--ir-mat:#e6e6d8;--builder-ink:var(--ir-ink);--muted:var(--ir-muted);background:var(--ir-paper);color:var(--ir-ink);container-type:inline-size;container-name:invitation-reference;padding-block:clamp(2.5rem,6vw,5rem)}
[data-builder-block]:is([data-layout="section-cta-action-masthead"],[data-layout="section-gallery-reference-canopy"],[data-layout="section-gallery-persistent-comparator"])[data-tone="tint"]{--ir-paper:#e9efeb;--ir-mat:#dce6dc}
[data-builder-block]:is([data-layout="section-cta-action-masthead"],[data-layout="section-gallery-reference-canopy"],[data-layout="section-gallery-persistent-comparator"])[data-tone="dark"]{--ir-paper:#19303a;--ir-ink:#f5f4e9;--ir-muted:#cddcd9;--ir-line:#738d8b;--ir-mat:#28434b}
[data-builder-block]:is([data-layout="section-cta-action-masthead"],[data-layout="section-gallery-reference-canopy"],[data-layout="section-gallery-persistent-comparator"])>.shell{max-width:76rem;margin:auto;padding-inline:clamp(1rem,4vw,3rem)}
[data-builder-block]:is([data-layout="section-cta-action-masthead"],[data-layout="section-gallery-reference-canopy"],[data-layout="section-gallery-persistent-comparator"]) h2{max-width:25ch;margin:0;font-size:clamp(2rem,4vw,3.25rem);line-height:1.1;letter-spacing:-.045em;font-weight:750;overflow-wrap:anywhere}
.builder-cta:is([data-layout="section-cta-action-masthead"])>.shell{display:grid;grid-template-columns:minmax(0,1fr);gap:1.75rem;align-items:start;justify-items:stretch}
.builder-cta:is([data-layout="section-cta-action-masthead"]) .builder-block-copy{display:grid;gap:1.5rem;min-width:0}
.builder-cta:is([data-layout="section-cta-action-masthead"]) .content-copy{max-width:60ch;margin:0;font-size:1.125rem;line-height:1.7;color:var(--ir-muted);overflow-wrap:anywhere}
.builder-cta:is([data-layout="section-cta-action-masthead"]) .builder-cta-button{display:block;min-width:44px;min-height:44px;max-width:100%;margin:0;padding:1rem 1.25rem;border:0;border-radius:0;background:var(--accent);color:var(--accent-text);font-size:1.125rem;font-weight:750;line-height:1.35;white-space:normal;text-decoration:none;overflow-wrap:anywhere}
.builder-cta:is([data-layout="section-cta-action-masthead"]) .builder-cta-button:focus-visible{outline:3px solid var(--ir-ink);outline-offset:5px}
/* The action leads; the invitation identifies and prepares that conversation. */
.builder-cta[data-layout="section-cta-action-masthead"] .builder-cta-button{border-block-end:5px solid var(--ir-ink)}
.builder-cta[data-layout="section-cta-action-masthead"] .builder-cta-button::after{content:"↗";display:inline-block;margin-inline-start:.5em;font-weight:400}
/* Every media asset remains a complete uncropped illustration. */
[data-builder-block]:is([data-layout="section-gallery-reference-canopy"],[data-layout="section-gallery-persistent-comparator"]) .gallery-grid.row{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:2rem 0 0;padding:0}
[data-builder-block]:is([data-layout="section-gallery-reference-canopy"],[data-layout="section-gallery-persistent-comparator"]) .gallery-card{display:block;width:auto;max-width:100%;min-width:0;margin:0;padding:0;align-self:start;background:var(--ir-mat)}
[data-builder-block]:is([data-layout="section-gallery-reference-canopy"],[data-layout="section-gallery-persistent-comparator"]) .gallery-card img{display:block;width:100%;max-width:100%;height:auto;aspect-ratio:auto;object-fit:contain;border-radius:0;box-shadow:none}
@container invitation-reference (min-width:56em){
.builder-cta[data-layout="section-cta-action-masthead"]>.shell{grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:2rem 3rem}
.builder-cta[data-layout="section-cta-action-masthead"] .builder-block-copy{display:contents}
.builder-cta[data-layout="section-cta-action-masthead"] .builder-cta-button{grid-row:1;grid-column:1/-1;font-size:clamp(2.5rem,6vw,5rem);line-height:1.04;letter-spacing:-.05em;padding:2.5rem 2rem}
.builder-cta[data-layout="section-cta-action-masthead"] h2{grid-row:2;grid-column:1;font-size:1.25rem;line-height:1.3;letter-spacing:-.02em;max-width:20ch;padding-block-start:.25rem}
.builder-cta[data-layout="section-cta-action-masthead"] .content-copy{grid-row:2;grid-column:2;font-size:1.125rem;max-width:none}
/* The broad setting has one shared lower apron of studies. */
[data-builder-block][data-layout="section-gallery-reference-canopy"] .gallery-grid:has(>.gallery-card:nth-child(2)){grid-template-columns:repeat(3,minmax(0,1fr));gap:0;padding:0 2rem 2rem;background:var(--ir-mat)}
[data-builder-block][data-layout="section-gallery-reference-canopy"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:first-child{grid-column:1/-1;margin-inline:-2rem;max-width:none;width:auto;padding-block-end:3rem;background:transparent}
[data-builder-block][data-layout="section-gallery-reference-canopy"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:not(:first-child){position:relative;z-index:1;padding:1rem;background:var(--ir-mat)}
[data-builder-block][data-layout="section-gallery-reference-canopy"] .gallery-card:nth-child(n+2):nth-child(-n+4){margin-block-start:-3rem;border-block-start:4px solid var(--accent)}
[data-builder-block][data-layout="section-gallery-reference-canopy"] .gallery-card:nth-child(n+5){border-block-start:1px solid var(--ir-line)}
/* Keep the reference visible while the later illustrations are considered. */
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2)){grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);column-gap:3rem;row-gap:2rem;align-items:start;position:relative}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:first-child{grid-column:1;grid-row:1/var(--ir-reference-end,2);position:sticky;top:1.5rem;padding:1rem;border-block-start:4px solid var(--accent);max-height:none}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:not(:first-child){grid-column:2;padding-block-end:2rem;border-block-end:1px solid var(--ir-line);background:transparent}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2):last-child){--ir-reference-end:2}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(3):last-child){--ir-reference-end:3}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(4):last-child){--ir-reference-end:4}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(5):last-child){--ir-reference-end:5}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(6):last-child){--ir-reference-end:6}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(7):last-child){--ir-reference-end:7}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(8):last-child){--ir-reference-end:8}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(9):last-child){--ir-reference-end:9}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(10):last-child){--ir-reference-end:10}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(11):last-child){--ir-reference-end:11}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(12):last-child){--ir-reference-end:12}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(2){grid-row:1}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(3){grid-row:2}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(4){grid-row:3}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(5){grid-row:4}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(6){grid-row:5}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(7){grid-row:6}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(8){grid-row:7}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(9){grid-row:8}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(10){grid-row:9}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(11){grid-row:10}
[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:nth-child(12){grid-row:11}
}
@container invitation-reference (max-width:24em){
[data-builder-block]:is([data-layout="section-cta-action-masthead"],[data-layout="section-gallery-reference-canopy"],[data-layout="section-gallery-persistent-comparator"]) h2{font-size:max(1rem,8cqi);max-width:none}
.builder-cta:is([data-layout="section-cta-action-masthead"]) .content-copy{font-size:1rem}
.builder-cta:is([data-layout="section-cta-action-masthead"]) .builder-cta-button{font-size:1rem;padding:1rem .5rem}
}
@media(prefers-reduced-motion:reduce){[data-builder-block][data-layout="section-gallery-persistent-comparator"] .gallery-grid:has(>.gallery-card:nth-child(2))>.gallery-card:first-child{position:static;top:auto}}
CSS;
    }
}
