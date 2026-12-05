<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

final class ReferenceDecisions
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-facts:is([data-layout="section-facts-product-fit-hub"],[data-layout="section-facts-collection-route-brief"]) > .shell{container-type:inline-size;container-name:reference-decisions}
.builder-facts:is([data-layout="section-facts-product-fit-hub"],[data-layout="section-facts-collection-route-brief"]) .builder-fact-list{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;margin:1.5rem 0 0;padding:0;list-style:none}
.builder-facts:is([data-layout="section-facts-product-fit-hub"],[data-layout="section-facts-collection-route-brief"]) .builder-fact-list>li{display:block;min-width:0;width:auto;max-width:100%;margin:0;padding:1.25rem;border:1px solid currentColor;border-radius:0;box-sizing:border-box;overflow-wrap:anywhere}
.builder-facts:is([data-layout="section-facts-product-fit-hub"],[data-layout="section-facts-collection-route-brief"]) .builder-fact-list strong{display:block;margin:0;font-size:1.2em;line-height:1.4}
.builder-facts:is([data-layout="section-facts-product-fit-hub"],[data-layout="section-facts-collection-route-brief"]) .builder-fact-list span{display:block;margin:.75rem 0 0;line-height:1.75}
@container reference-decisions (min-width:48em){
 .builder-facts[data-layout="section-facts-product-fit-hub"] .builder-fact-list:has(>li:nth-child(5)):not(:has(>li:nth-child(6))){grid-template-columns:minmax(0,1fr) minmax(0,1.2fr) minmax(0,1fr)}
 .builder-facts[data-layout="section-facts-product-fit-hub"] .builder-fact-list:has(>li:nth-child(5)):not(:has(>li:nth-child(6)))>li:first-child{grid-column:2;grid-row:1/3;display:flex;flex-direction:column;justify-content:center;border-width:2px}
 .builder-facts[data-layout="section-facts-product-fit-hub"] .builder-fact-list:has(>li:nth-child(5)):not(:has(>li:nth-child(6)))>li:nth-child(2){grid-column:1;grid-row:1}
 .builder-facts[data-layout="section-facts-product-fit-hub"] .builder-fact-list:has(>li:nth-child(5)):not(:has(>li:nth-child(6)))>li:nth-child(3){grid-column:3;grid-row:1}
 .builder-facts[data-layout="section-facts-product-fit-hub"] .builder-fact-list:has(>li:nth-child(5)):not(:has(>li:nth-child(6)))>li:nth-child(4){grid-column:1;grid-row:2}
 .builder-facts[data-layout="section-facts-product-fit-hub"] .builder-fact-list:has(>li:nth-child(5)):not(:has(>li:nth-child(6)))>li:nth-child(5){grid-column:3;grid-row:2}
 .builder-facts[data-layout="section-facts-collection-route-brief"] .builder-fact-list:has(>li:nth-child(6)){grid-template-columns:repeat(2,minmax(0,1fr))}
 .builder-facts[data-layout="section-facts-collection-route-brief"] .builder-fact-list:has(>li:nth-child(6))>li:is(:first-child,:last-child){grid-column:1/-1;max-width:78ch;justify-self:center;text-align:center;border:0;border-block:2px solid currentColor}
 .builder-facts[data-layout="section-facts-collection-route-brief"] .builder-fact-list:has(>li:nth-child(6))>li:nth-child(2){grid-column:1;grid-row:2}
 .builder-facts[data-layout="section-facts-collection-route-brief"] .builder-fact-list:has(>li:nth-child(6))>li:nth-child(3){grid-column:1;grid-row:3}
 .builder-facts[data-layout="section-facts-collection-route-brief"] .builder-fact-list:has(>li:nth-child(6))>li:nth-child(4){grid-column:2;grid-row:2}
 .builder-facts[data-layout="section-facts-collection-route-brief"] .builder-fact-list:has(>li:nth-child(6))>li:nth-child(5){grid-column:2;grid-row:3}
 .builder-facts[data-layout="section-facts-collection-route-brief"] .builder-fact-list:has(>li:nth-child(6))>li:nth-child(n+2):nth-child(-n+5){border:0;border-inline-start:2px solid currentColor}
}
CSS;
    }
}
