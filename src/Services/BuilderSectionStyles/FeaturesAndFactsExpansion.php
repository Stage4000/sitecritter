<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Content flow and explicit relationships, with complete linear fallbacks. */
final class FeaturesAndFactsExpansion
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block][data-layout="section-features-clause-flow"] > .shell,
[data-builder-block][data-layout="section-features-brief-branches"] > .shell,
[data-builder-block][data-layout="section-features-bookend-lanes"] > .shell,
.builder-facts[data-layout="section-facts-run-in-glossary"] > .shell,
.builder-facts[data-layout="section-facts-responsibility-tree"] > .shell { container-type:inline-size; container-name:ff-expansion; }

[data-builder-block][data-layout="section-features-clause-flow"] .feature-list,
[data-builder-block][data-layout="section-features-brief-branches"] .feature-list,
[data-builder-block][data-layout="section-features-bookend-lanes"] .feature-list,
.builder-facts[data-layout="section-facts-run-in-glossary"] .builder-fact-list,
.builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list {
    display:grid; grid-template-columns:minmax(0,1fr); gap:1rem;
    padding:0; margin:1.75rem 0 0; list-style:none; min-width:0;
}
[data-builder-block][data-layout="section-features-clause-flow"] .feature-list > li,
[data-builder-block][data-layout="section-features-brief-branches"] .feature-list > li,
[data-builder-block][data-layout="section-features-bookend-lanes"] .feature-list > li,
.builder-facts[data-layout="section-facts-run-in-glossary"] .builder-fact-list > li,
.builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list > li {
    min-width:0; max-width:100%; width:auto; margin:0;
    padding:1rem 0; border:0; border-block-start:1px solid currentColor; border-radius:0;
    line-height:1.7; overflow-wrap:anywhere;
}
.builder-facts[data-layout="section-facts-run-in-glossary"] .builder-fact-list strong,
.builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list strong { display:block; font-size:1.1em; line-height:1.4; overflow-wrap:anywhere; }
.builder-facts[data-layout="section-facts-run-in-glossary"] .builder-fact-list span,
.builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list span { display:block; margin-block-start:.65rem; line-height:1.7; overflow-wrap:anywhere; }

/* Content-sized clauses wrap as a reading ribbon, not an equal-column deck. */
[data-builder-block][data-layout="section-features-clause-flow"] .feature-list { display:flex; flex-wrap:wrap; gap:1rem 1.5rem; align-items:baseline; }
[data-builder-block][data-layout="section-features-clause-flow"] .feature-list > li { flex:0 1 auto; max-width:100%; padding:.65rem 0; border-block-start:0; border-block-end:1px solid currentColor; font-size:1.15em; }

/* A term can begin its paragraph rather than occupy a separate label lane. */
.builder-facts[data-layout="section-facts-run-in-glossary"] .builder-fact-list { display:block; max-width:76ch; }
.builder-facts[data-layout="section-facts-run-in-glossary"] .builder-fact-list strong { display:inline; margin-inline-end:.35em; }
.builder-facts[data-layout="section-facts-run-in-glossary"] .builder-fact-list span { display:inline; margin:0; }

/* Query thresholds follow the container's text size, including enlarged text. */
@container ff-expansion (min-width:44em) {
    /* The shared brief branches into peer responsibilities and rejoins at review. */
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) {
        position:relative; grid-template-columns:repeat(3,minmax(0,1fr)); gap:2rem;
    }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li { position:relative; border:0; padding:1.25rem .5rem; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:first-child { grid-column:1 / -1; grid-row:1; max-width:56ch; justify-self:center; text-align:center; font-weight:700; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(2) { grid-column:1; grid-row:2; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(3) { grid-column:2; grid-row:2; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(4) { grid-column:3; grid-row:2; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:last-child { grid-column:1 / -1; grid-row:3; max-width:56ch; justify-self:center; text-align:center; font-weight:700; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6)))::before,
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6)))::after { content:""; grid-column:1 / -1; width:70%; justify-self:center; align-self:start; border-block-start:1px solid currentColor; pointer-events:none; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6)))::before { grid-row:2; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6)))::after { grid-row:3; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(n + 2):nth-child(-n + 4)::before { content:""; position:absolute; inset-block-start:0; inset-inline-start:50%; height:1rem; border-inline-start:1px solid currentColor; pointer-events:none; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(n + 2):nth-child(-n + 4)::after { content:""; position:absolute; inset-block-end:-2rem; inset-inline-start:50%; height:2rem; border-inline-start:1px solid currentColor; pointer-events:none; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:first-child::after { content:""; position:absolute; inset-inline-start:50%; inset-block-end:-2rem; height:2rem; border-inline-start:1px solid currentColor; pointer-events:none; }
    [data-builder-block][data-layout="section-features-brief-branches"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:last-child::before { content:""; position:absolute; inset-inline-start:50%; inset-block-start:0; height:1rem; border-inline-start:1px solid currentColor; pointer-events:none; }
}

@container ff-expansion (min-width:50em) {
    /* Two persistent bookends frame three practical notes, not a featured list item. */
    [data-builder-block][data-layout="section-features-bookend-lanes"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) { grid-template-columns:repeat(3,minmax(0,1fr)); gap:1rem 1.5rem; }
    [data-builder-block][data-layout="section-features-bookend-lanes"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:first-child { grid-column:1; grid-row:1 / 4; display:flex; align-items:center; border:0; border-inline-end:2px solid currentColor; padding-inline-end:1.5rem; font-size:1.1em; }
    [data-builder-block][data-layout="section-features-bookend-lanes"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(2) { grid-column:2; grid-row:1; }
    [data-builder-block][data-layout="section-features-bookend-lanes"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(3) { grid-column:2; grid-row:2; }
    [data-builder-block][data-layout="section-features-bookend-lanes"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(4) { grid-column:2; grid-row:3; }
    [data-builder-block][data-layout="section-features-bookend-lanes"] .feature-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:last-child { grid-column:3; grid-row:1 / 4; display:flex; align-items:center; border:0; border-inline-start:2px solid currentColor; padding-inline-start:1.5rem; font-size:1.1em; }

    /* Scope branches through responsibilities to their corresponding records. */
    .builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) { position:relative; grid-template-columns:repeat(3,minmax(0,1fr)); grid-template-rows:repeat(2,minmax(0,1fr)); gap:1.5rem 2rem; }
    .builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li { position:relative; padding:1rem; border:1px solid currentColor; }
    .builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:first-child { grid-column:1; grid-row:1 / 3; align-content:center; display:grid; }
    .builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(2) { grid-column:2; grid-row:1; }
    .builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(3) { grid-column:2; grid-row:2; }
    .builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(4) { grid-column:3; grid-row:1; }
    .builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(5) { grid-column:3; grid-row:2; }
    .builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6))) > li:nth-child(n + 2)::before { content:""; position:absolute; inset-inline-start:-2rem; inset-block-start:50%; width:2rem; border-block-start:1px solid currentColor; pointer-events:none; }
    .builder-facts[data-layout="section-facts-responsibility-tree"] .builder-fact-list:has(> li:nth-child(5)):not(:has(> li:nth-child(6)))::before { content:""; position:absolute; inset-inline-start:calc((100% - 4rem) / 3 + 1rem); inset-block-start:calc(25% - .375rem); inset-block-end:calc(25% - .375rem); border-inline-end:1px solid currentColor; pointer-events:none; }
}

CSS;
    }
}
