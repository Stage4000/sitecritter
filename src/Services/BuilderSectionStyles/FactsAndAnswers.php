<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Qualitative fact priorities and native disclosure reading relationships. */
final class FactsAndAnswers
{
    public static function css(): string
    {
        return <<<'CSS'
/* Arrival is one primary explanation with an adjacent support index. */
.builder-facts[data-layout="section-facts-arrival-brief"] .builder-fact-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;margin:1.75rem 0 0;padding:0;list-style:none}
.builder-facts[data-layout="section-facts-arrival-brief"] .builder-fact-list > li{width:100%;max-width:100%;min-width:0;margin:0;padding:1rem 0 0;border:0;border-block-start:1px solid currentColor;border-radius:0}
.builder-facts[data-layout="section-facts-arrival-brief"] .builder-fact-list strong{display:block;font-size:1.1rem;line-height:1.4}
.builder-facts[data-layout="section-facts-arrival-brief"] .builder-fact-list span{display:block;margin-block-start:.65rem;line-height:1.7;overflow-wrap:anywhere}
.builder-facts[data-layout="section-facts-arrival-brief"] .builder-fact-list > li:first-child{padding-block-start:1.5rem;border-block-start-width:3px}
.builder-facts[data-layout="section-facts-arrival-brief"] .builder-fact-list > li:first-child strong{font-size:1rem;letter-spacing:.035em}
.builder-facts[data-layout="section-facts-arrival-brief"] .builder-fact-list > li:first-child span{margin-block-start:1rem;font-size:clamp(1.35rem,2.8vw,2rem);line-height:1.45;max-width:34ch}
@media (min-width:768px){
 .builder-facts[data-layout="section-facts-arrival-brief"] .builder-fact-list.row:has(> :nth-child(4)){grid-template-columns:minmax(0,7fr) minmax(0,5fr);column-gap:clamp(2rem,5vw,4rem);row-gap:1.5rem}
 .builder-facts[data-layout="section-facts-arrival-brief"] .builder-fact-list.row:has(> :nth-child(4)) > li:first-child{grid-column:1;grid-row:1/span 3;align-self:start}
 .builder-facts[data-layout="section-facts-arrival-brief"] .builder-fact-list.row:has(> :nth-child(4)) > li:not(:first-child){grid-column:2}
}

/* The practical explanation leads; its short value is a quiet caption below it. */
.builder-facts[data-layout="section-facts-captioned-preparation"] .builder-fact-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:2rem;margin:1.75rem 0 0;padding:0;list-style:none}
.builder-facts[data-layout="section-facts-captioned-preparation"] .builder-fact-list > li{display:flex;flex-direction:column;justify-content:space-between;gap:1.5rem;width:100%;max-width:100%;min-width:0;margin:0;padding:1.5rem 0 0;border:0;border-block-start:3px solid currentColor;border-radius:0}
.builder-facts[data-layout="section-facts-captioned-preparation"] .builder-fact-list span{order:0;display:block;margin:0;font-size:clamp(1.15rem,1.8vw,1.45rem);line-height:1.6;color:var(--builder-ink);overflow-wrap:anywhere}
.builder-facts[data-layout="section-facts-captioned-preparation"] .builder-fact-list strong{order:1;display:block;margin:0;padding-inline-start:.75rem;border-inline-start:3px solid currentColor;font-size:1rem;line-height:1.5;color:var(--muted);overflow-wrap:anywhere}
@media (min-width:768px){
 .builder-facts[data-layout="section-facts-captioned-preparation"] .builder-fact-list.row{grid-template-columns:repeat(3,minmax(0,1fr));column-gap:clamp(1.5rem,3vw,2.5rem)}
 .builder-facts[data-layout="section-facts-captioned-preparation"] .builder-fact-list>li:last-child:nth-child(3n+1){grid-column:1/-1}
 .builder-facts[data-layout="section-facts-captioned-preparation"] .builder-fact-list>li:last-child:nth-child(3n+2){grid-column:2/-1}
}

/* Each open disclosure has its own question lane and complete answer lane. */
.builder-faq[data-layout="section-faq-answer-desk"] .builder-faq-entries.row{display:block;margin:1.75rem 0 0;padding:0;border-block-start:2px solid currentColor}
.builder-faq[data-layout="section-faq-answer-desk"] .builder-faq-entries > details{width:100%;max-width:100%;min-width:0;margin:0;padding:0;border:0;border-block-end:1px solid currentColor;border-radius:0;overflow:visible}
.builder-faq[data-layout="section-faq-answer-desk"] .builder-faq-entries > details > summary{min-height:44px;padding:1.25rem .25rem;list-style-position:inside;font-size:1.15rem;line-height:1.5;overflow-wrap:anywhere}
.builder-faq[data-layout="section-faq-answer-desk"] .builder-faq-entries > details > .content-copy{max-width:none;margin:0;padding:0 .25rem 1.5rem;line-height:1.8;overflow-wrap:anywhere}
.builder-faq[data-layout="section-faq-answer-desk"] .builder-faq-entries > details > summary:focus-visible{outline:3px solid var(--builder-ink,currentColor);outline-offset:4px;border-radius:.25rem}
@media (min-width:768px){
 .builder-faq[data-layout="section-faq-answer-desk"] .builder-faq-entries > details[open]{display:grid;grid-template-columns:minmax(0,4fr) minmax(0,8fr);column-gap:clamp(1.5rem,4vw,3rem)}
 .builder-faq[data-layout="section-faq-answer-desk"] .builder-faq-entries > details[open] > summary{grid-column:1;grid-row:1;align-self:start}
 .builder-faq[data-layout="section-faq-answer-desk"] .builder-faq-entries > details[open] > .content-copy{grid-column:2;grid-row:1;margin-block:1.25rem;padding-block:0;padding-inline:1.5rem 0;border-inline-start:1px solid currentColor}
}

/* Long explanations use an actual reading flow, not a grid of answer cards. */
.builder-faq[data-layout="section-faq-reading-columns"] .builder-faq-entries.row{display:block;margin:1.75rem 0 0;padding:0;border-block-start:3px solid currentColor}
.builder-faq[data-layout="section-faq-reading-columns"] .builder-faq-entries > details{width:100%;max-width:100%;min-width:0;margin:0;padding:0;border:0;border-block-end:1px solid currentColor;border-radius:0;overflow:visible}
.builder-faq[data-layout="section-faq-reading-columns"] .builder-faq-entries > details > summary{min-height:44px;padding:1.25rem .25rem;list-style-position:inside;font-size:clamp(1.2rem,2vw,1.55rem);line-height:1.4;overflow-wrap:anywhere}
.builder-faq[data-layout="section-faq-reading-columns"] .builder-faq-entries > details[open] > summary{border-block-end:1px solid currentColor}
.builder-faq[data-layout="section-faq-reading-columns"] .builder-faq-entries > details > .content-copy{max-width:none;margin:0;padding:1.5rem .25rem 2rem;line-height:1.8;overflow-wrap:anywhere;orphans:3;widows:3}
.builder-faq[data-layout="section-faq-reading-columns"] .builder-faq-entries > details > summary:focus-visible{outline:3px solid var(--builder-ink,currentColor);outline-offset:4px;border-radius:.25rem}
@media (min-width:768px){
 .builder-faq[data-layout="section-faq-reading-columns"] .builder-faq-entries > details > .content-copy{column-count:2;column-width:20rem;column-gap:clamp(2rem,5vw,4rem);column-rule:1px solid currentColor}
}
CSS;
    }
}
