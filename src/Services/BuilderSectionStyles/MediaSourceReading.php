<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Native two-axis illustration comparison and bounded words with an attached source. */
final class MediaSourceReading
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-gallery-comparison-workboard"],[data-layout="section-testimonials-attached-source-notes"]){container-type:inline-size;--source-paper:#fff}
[data-builder-block]:is([data-layout="section-gallery-comparison-workboard"],[data-layout="section-testimonials-attached-source-notes"])[data-tone="tint"]{--source-paper:#edf5fa}
[data-builder-block]:is([data-layout="section-gallery-comparison-workboard"],[data-layout="section-testimonials-attached-source-notes"])[data-tone="dark"]{--source-paper:#152a36}
[data-builder-block]:is([data-layout="section-gallery-comparison-workboard"],[data-layout="section-testimonials-attached-source-notes"]) h2{font-size:clamp(1.4rem,3vw,2rem);line-height:1.25;overflow-wrap:normal;word-break:normal}

/* A shared comparison surface; each full illustration is smaller than its viewing window. */
[data-builder-block][data-layout="section-gallery-comparison-workboard"] .gallery-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;width:auto;max-width:100%;margin:1.75rem 0 0;padding:0}
[data-builder-block][data-layout="section-gallery-comparison-workboard"] .gallery-grid > .gallery-card{display:block;width:auto;max-width:100%;min-width:0;margin:0;padding:0}
[data-builder-block][data-layout="section-gallery-comparison-workboard"] .gallery-card img{display:block;width:100%;max-width:100%;height:auto;aspect-ratio:auto;object-fit:contain;border-radius:0;box-shadow:none}
[data-builder-block][data-layout="section-gallery-comparison-workboard"] .gallery-grid:focus-visible{outline:3px solid var(--builder-ink,currentColor);outline-offset:4px}
@media(min-height:36rem){
@container(min-width:60em){
 [data-builder-block][data-layout="section-gallery-comparison-workboard"] .gallery-grid:has(>.gallery-card:nth-child(4)){grid-template-columns:repeat(2,36rem);grid-auto-rows:min-content;gap:1.5rem;max-block-size:34rem;overflow:auto;overscroll-behavior:contain;padding:1rem;border:1px solid currentColor;scroll-padding:1rem}
}
}
@media print{
 [data-builder-block][data-layout="section-gallery-comparison-workboard"] .gallery-grid{grid-template-columns:minmax(0,1fr)!important;max-block-size:none!important;overflow:visible!important}
}

/* Source credit sits outside the bounded statement, connected without generated wording. */
.builder-testimonials[data-layout="section-testimonials-attached-source-notes"] .builder-structured-list{display:block;min-width:0;max-width:56rem;margin:1.75rem 0 0;padding:0}
.builder-testimonials[data-layout="section-testimonials-attached-source-notes"] .builder-entry{display:grid;grid-template-columns:minmax(0,1fr);grid-template-rows:auto 1.25rem auto auto;gap:0;min-width:0;width:auto;max-width:100%;margin:0 0 2rem;padding:0;border:0;border-radius:0;overflow:visible}
.builder-testimonials[data-layout="section-testimonials-attached-source-notes"] blockquote{grid-column:1/-1;grid-row:1;min-width:0;margin:0;padding:clamp(.65rem,2.5vw,1.5rem);border:1px solid currentColor;border-radius:.85rem;background:var(--source-paper)}
.builder-testimonials[data-layout="section-testimonials-attached-source-notes"] blockquote p{margin:0;font-size:clamp(1.2rem,2.5vw,1.85rem);line-height:1.5;overflow-wrap:normal;word-break:normal}
.builder-testimonials[data-layout="section-testimonials-attached-source-notes"] .builder-entry::after{content:"";grid-column:1/-1;grid-row:2;justify-self:start;align-self:start;width:1rem;height:1rem;margin-block-start:-.55rem;margin-inline-start:1.5rem;border-inline-end:1px solid currentColor;border-block-end:1px solid currentColor;transform:rotate(45deg);background:var(--source-paper);pointer-events:none}
.builder-testimonials[data-layout="section-testimonials-attached-source-notes"] figcaption{grid-column:1/-1;grid-row:3;display:grid;gap:.3rem;min-width:0;margin:0;padding:0;color:var(--muted);font-size:1rem;line-height:1.65;overflow-wrap:normal;word-break:normal}
.builder-testimonials[data-layout="section-testimonials-attached-source-notes"] .builder-entry-image{grid-column:1/-1;grid-row:3;display:block;width:4rem;max-width:100%;height:auto;aspect-ratio:auto;margin:0 0 .75rem;object-fit:contain;border-radius:0}
.builder-testimonials[data-layout="section-testimonials-attached-source-notes"] .builder-entry:has(>.builder-entry-image) figcaption{grid-row:4}
@container(min-width:48em){
 .builder-testimonials[data-layout="section-testimonials-attached-source-notes"] .builder-entry:has(>.builder-entry-image){grid-template-columns:4rem minmax(0,1fr);column-gap:1rem}
 .builder-testimonials[data-layout="section-testimonials-attached-source-notes"] .builder-entry:has(>.builder-entry-image) .builder-entry-image{grid-column:1;grid-row:3;margin:0}
 .builder-testimonials[data-layout="section-testimonials-attached-source-notes"] .builder-entry:has(>.builder-entry-image) figcaption{grid-column:2;grid-row:3}
}
CSS;
    }

    public static function comparison(): string
    {
        return <<<'CSS'
/* Paired views. Saved boards without comparison retain their original geometry. */
[data-layout="section-gallery-comparison-workboard"]:has([data-compare-photos]) h2 {
    display:flex; align-items:center; justify-content:space-between; gap:.55em;
    margin:0; padding:.35em 0 .5em; border-top:1px solid currentColor;
    font-size:clamp(2rem,5.5cqw,4.6rem); line-height:1.06; letter-spacing:-.045em;
    overflow-wrap:anywhere; text-wrap:balance;
}
[data-layout="section-gallery-comparison-workboard"]:has([data-compare-photos]) h2::after {
    content:""; flex:none; width:1.42em; height:.93em;
    background:repeating-linear-gradient(90deg,currentColor 0 .06em,transparent .06em .13em);
    border-radius:1em 1em 0 0;
}
[data-layout="section-gallery-comparison-workboard"] .gallery-grid[data-compare-photos] {
    grid-template-columns:minmax(0,1fr); gap:1.5rem; counter-reset:garden-view;
    overflow:visible; max-block-size:none; padding:0; margin:0; border:0;
}
[data-layout="section-gallery-comparison-workboard"] [data-compare-photos] > .gallery-card {
    counter-increment:garden-view; align-self:start; scroll-snap-align:start;
}
[data-layout="section-gallery-comparison-workboard"] [data-compare-photos] > .gallery-card img {
    aspect-ratio:3 / 2; object-fit:contain;
}
[data-layout="section-gallery-comparison-workboard"] [data-compare-photos] .gallery-card > .gallery-caption {
    display:flex; align-items:baseline; margin:.7em 0 0; padding:0 0 .75em; gap:.9em;
    font-size:1rem; border-bottom:1px solid color-mix(in srgb,currentColor 30%,transparent);
}
[data-layout="section-gallery-comparison-workboard"] [data-compare-photos] .gallery-caption::before {
    content:counter(garden-view,decimal-leading-zero); flex:none;
    font:600 .78em/1.3 ui-monospace,monospace; font-variant-numeric:tabular-nums;
}
@container (max-width:25rem) {
    [data-layout="section-gallery-comparison-workboard"]:has([data-compare-photos]) h2 { display:block; }
    [data-layout="section-gallery-comparison-workboard"]:has([data-compare-photos]) h2::after { display:none; }
    [data-layout="section-gallery-comparison-workboard"] [data-compare-photos] .gallery-card > .gallery-caption { display:block; }
    [data-layout="section-gallery-comparison-workboard"] [data-compare-photos] .gallery-caption::before { margin-right:.8em; }
}
@container (min-width:44rem) {
    [data-builder-block][data-layout="section-gallery-comparison-workboard"] .gallery-grid[data-compare-photos]:has(> .gallery-card) {
        grid-template-columns:repeat(2,minmax(0,1fr)); gap:1.8rem clamp(1rem,2cqw,2.5rem);
        padding:0; border:0; max-block-size:none; overflow:visible;
    }
    [data-layout="section-gallery-comparison-workboard"] [data-compare-photos] > .gallery-card:nth-child(odd):last-child {
        grid-column:1/-1;
    }
    @media screen and (min-height:42rem) and (prefers-reduced-motion:no-preference) {
        [data-builder-block][data-layout="section-gallery-comparison-workboard"] .gallery-grid[data-compare-photos]:has(> .gallery-card:nth-child(4)) {
            max-block-size:min(41rem,74svh); padding-inline-end:.5rem;
            overflow:auto; scroll-snap-type:y proximity; scroll-padding:0;
        }
    }
}
CSS;
    }
}
