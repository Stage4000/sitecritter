<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Responsibility intersection and nested scope references using existing typed fields. */
final class ScopeRelationships
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-features-shared-brief-intersection"],[data-layout="section-facts-nested-work-boundaries"]){container-type:inline-size;--scope-paper:#fff}
[data-builder-block]:is([data-layout="section-features-shared-brief-intersection"],[data-layout="section-facts-nested-work-boundaries"])[data-tone="tint"]{--scope-paper:#edf5fa}
[data-builder-block]:is([data-layout="section-features-shared-brief-intersection"],[data-layout="section-facts-nested-work-boundaries"])[data-tone="dark"]{--scope-paper:#152a36}
[data-builder-block]:is([data-layout="section-features-shared-brief-intersection"],[data-layout="section-facts-nested-work-boundaries"]) h2{font-size:clamp(1.4rem,3vw,2rem);line-height:1.25;overflow-wrap:normal;word-break:normal}

/* The agreed brief belongs to both responsibility sets. */
[data-builder-block][data-layout="section-features-shared-brief-intersection"] .feature-list{display:block;min-width:0;max-width:none;margin:1.75rem 0 0;padding:0;list-style:none;line-height:1.8}
[data-builder-block][data-layout="section-features-shared-brief-intersection"] .feature-list > li{display:block;min-width:0;width:100%;max-width:100%;margin:0 0 1.25rem;padding:1rem 0;border:0;border-block-end:1px solid currentColor;border-radius:0;overflow-wrap:normal;word-break:normal}
[data-builder-block][data-layout="section-features-shared-brief-intersection"] .feature-list > li:nth-child(2){font-weight:650}
@container(min-width:66em){
 [data-builder-block][data-layout="section-features-shared-brief-intersection"] .feature-list:has(>li:nth-child(3):last-child){position:relative;isolation:isolate;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1.25rem;align-items:center;min-height:24rem}
 [data-builder-block][data-layout="section-features-shared-brief-intersection"] .feature-list:has(>li:nth-child(3):last-child)::before,[data-builder-block][data-layout="section-features-shared-brief-intersection"] .feature-list:has(>li:nth-child(3):last-child)::after{content:"";position:absolute;inset-block:0;width:64%;box-sizing:border-box;border:1px solid currentColor;border-radius:50%;z-index:-1;pointer-events:none}
 [data-builder-block][data-layout="section-features-shared-brief-intersection"] .feature-list:has(>li:nth-child(3):last-child)::before{inset-inline-start:0}
 [data-builder-block][data-layout="section-features-shared-brief-intersection"] .feature-list:has(>li:nth-child(3):last-child)::after{inset-inline-end:0}
 [data-builder-block][data-layout="section-features-shared-brief-intersection"] .feature-list:has(>li:nth-child(3):last-child) > li{justify-self:center;max-width:15rem;margin:0;padding:1rem;border:0;background:var(--scope-paper)}
}

/* Broad context, its particular brief, and the decision within that brief. */
.builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list{display:block;min-width:0;max-width:none;margin:1.75rem 0 0;padding:0;list-style:none}
.builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list > li{display:block;min-width:0;width:100%;max-width:100%;margin:0 0 1.25rem;padding:clamp(.65rem,2.5vw,1rem);border:1px solid currentColor;border-radius:0}
.builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list > li > strong{display:block;min-width:0;max-width:100%;margin:0 0 .6rem;font-size:1.2rem;line-height:1.5;overflow-wrap:normal;word-break:normal}
.builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list > li > span{display:block;min-width:0;max-width:100%;margin:0;font-size:1rem;line-height:1.8;overflow-wrap:normal;word-break:normal}
@supports(grid-template-rows:subgrid){
 @container(min-width:60em){
  .builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list:has(>li:nth-child(3):last-child){display:grid;grid-template-columns:1rem 1rem minmax(0,1fr) 1rem 1rem;grid-template-rows:repeat(6,auto) .75rem .75rem;gap:0}
  .builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list:has(>li:nth-child(3):last-child) > li{display:grid;grid-template-columns:subgrid;grid-template-rows:subgrid;gap:0;align-content:stretch;min-width:0;width:auto;max-width:100%;margin:0;padding:0;border:1px solid currentColor;background:transparent}
  .builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list:has(>li:nth-child(3):last-child) > li > strong{grid-column:1/-1;grid-row:1;margin:0;padding:1.1rem 1.25rem .3rem}
  .builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list:has(>li:nth-child(3):last-child) > li > span{grid-column:1/-1;grid-row:2;margin:0;padding:0 1.25rem 1.4rem}
  .builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list:has(>li:nth-child(3):last-child) > li:nth-child(1){grid-column:1/-1;grid-row:1/9}
  .builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list:has(>li:nth-child(3):last-child) > li:nth-child(2){grid-column:2/-2;grid-row:3/8}
  .builder-facts[data-layout="section-facts-nested-work-boundaries"] .builder-fact-list:has(>li:nth-child(3):last-child) > li:nth-child(3){grid-column:3/-3;grid-row:5/7}
 }
}
CSS;
    }
}
