<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Running process chapters and a commercial-basis-first offer reader. */
final class CoverageDecisions
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-process[data-layout="section-process-relocation-stage-chapters"],.builder-pricing[data-layout="section-pricing-occasion-quote-headline"]{container-type:inline-size}
.builder-process[data-layout="section-process-relocation-stage-chapters"] > .shell,.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] > .shell{max-width:72rem;margin-inline:auto;padding-inline:1.25rem}
.builder-process[data-layout="section-process-relocation-stage-chapters"]{--chapter-paper:#fff}
.builder-process[data-layout="section-process-relocation-stage-chapters"][data-tone="tint"]{--chapter-paper:#edf5fa}
.builder-process[data-layout="section-process-relocation-stage-chapters"][data-tone="dark"]{--chapter-paper:#152a36}
.builder-process[data-layout="section-process-relocation-stage-chapters"] > .shell > .builder-structured-list{display:block;padding:0;margin:2rem 0 0;counter-reset:builder-step}
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry{display:grid;grid-template-columns:3ch minmax(0,1fr);gap:0 1.1rem;align-items:start;width:100%;max-width:100%;min-width:0;margin:0;padding:0 0 2rem;border:0;border-radius:0;overflow:visible;counter-increment:builder-step}
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry::before{content:counter(builder-step,decimal-leading-zero);grid-column:1;grid-row:1;padding-block:.8rem;font-size:1.25rem;line-height:1.4;min-width:0;white-space:nowrap;z-index:2;background:var(--chapter-paper)}
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry-copy{display:contents}
.builder-process[data-layout="section-process-relocation-stage-chapters"] h3{grid-column:2;grid-row:1;margin:0;padding-block:.8rem;border-block-start:2px solid currentColor;background:var(--chapter-paper);font-size:clamp(1.3rem,2.5vw,1.8rem);line-height:1.35;min-width:0;z-index:1}
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry .content-copy{grid-column:2;grid-row:2;max-width:72ch;margin:0;padding-block:1rem 1.5rem;font-size:1.05rem;line-height:1.85;min-width:0;overflow-wrap:normal;word-break:normal}
@media(prefers-reduced-motion:no-preference) and (min-height:36rem){@container(min-width:60em){
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry{display:flow-root;padding-block-end:3rem}
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry-copy{display:block;width:100%;max-width:100%;min-width:0;margin:0;padding:0}
.builder-process[data-layout="section-process-relocation-stage-chapters"] h3{position:sticky;inset-block-start:0;grid-column:1/-1;padding-inline-start:3.5rem;border-block-start-width:3px}
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry::before{display:block;float:inline-start;width:3ch;position:sticky;inset-block-start:0;align-self:start;padding-block-start:1rem;border-block-start:3px solid currentColor}
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry .content-copy{grid-column:1/-1;margin-inline-start:clamp(3rem,12vw,10rem);padding-block-start:1.5rem}
}}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] > .shell > .content-copy{max-width:76ch;line-height:1.75}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] > .shell > .builder-pricing-list{display:block;margin:2rem 0 0;padding:0}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-card{display:grid;grid-template-columns:minmax(0,1fr);gap:1rem;width:100%;max-width:100%;min-width:0;margin:0 0 2.5rem;padding:1.5rem 0 0;border:0;border-block-start:3px solid currentColor;border-radius:0;background:transparent}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-card>*{min-width:0;max-width:100%;margin:0;overflow-wrap:normal;word-break:normal}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-card h3{font-size:1.2rem;line-height:1.4;font-weight:600}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-badge{padding:0;border:0;border-radius:0;font-size:.95rem;font-weight:400;line-height:1.5}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-card .builder-price-value{font-size:clamp(1.75rem,4.4vw,3.4rem);font-weight:750;line-height:1.15;max-width:24ch}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-unit{font-size:1rem;line-height:1.65;max-width:64ch;padding-block-end:1.25rem}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-card .content-copy{font-size:1.05rem;line-height:1.85;max-width:56ch}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-features{margin:0;padding:1.25rem 0 1.25rem 1.25rem;border-block-start:1px solid currentColor;line-height:1.7}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-action{display:inline-flex;justify-self:start;align-items:center;justify-content:center;width:auto;max-width:100%;min-height:44px;padding:.85rem 1.2rem;border:1px solid currentColor;border-radius:0;font-size:1rem;line-height:1.5;white-space:normal;text-align:center;background:var(--accent);color:var(--accent-text)}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-action:focus-visible{outline:3px solid var(--builder-ink,currentColor);outline-offset:4px}
@container(min-width:60em){
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-card{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:1rem 3rem;padding-block-start:1.5rem}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-badge{grid-column:2;grid-row:1;justify-self:end;align-self:center}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-card h3{grid-column:1;grid-row:1}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-card .builder-price-value{grid-column:1/-1;grid-row:2;max-width:none}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-unit{grid-column:1/-1;grid-row:3;max-width:none;border-block-end:1px solid currentColor}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-card>.content-copy{grid-column:1;grid-row:4;align-self:start}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-features{grid-column:2;grid-row:4;border-block-start:0;padding-block-start:0}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-action{grid-column:1/-1;grid-row:5}
}
@container(max-width:32em){
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry{grid-template-columns:minmax(0,1fr);gap:0}
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry::before{grid-column:1;grid-row:1;padding-block:.5rem}
.builder-process[data-layout="section-process-relocation-stage-chapters"] h3{grid-column:1;grid-row:2}
.builder-process[data-layout="section-process-relocation-stage-chapters"] .builder-entry .content-copy{grid-column:1;grid-row:3}
}
@container(max-width:15em){
.builder-process[data-layout="section-process-relocation-stage-chapters"] h2,.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] h2{font-size:1rem;overflow-wrap:normal}
.builder-process[data-layout="section-process-relocation-stage-chapters"] h3{font-size:1rem}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-card .builder-price-value{font-size:1.1rem}
.builder-pricing[data-layout="section-pricing-occasion-quote-headline"] .builder-price-features{padding-inline-start:.75rem}
}
CSS;
    }
}
