<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Unregistered expansion candidates using the existing card and ordered-step DOM. */
final class DecisionAndJourneyExpansion
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-cards[data-layout="section-cards-participation-choice-rail"] > .shell > .builder-structured-list,
.builder-cards[data-layout="section-cards-venue-address-panels"] > .shell > .builder-structured-list {
    display:grid; grid-template-columns:minmax(0,1fr); gap:1.5rem; margin:1.5rem 0 0; padding:0;
}
.builder-cards[data-layout="section-cards-participation-choice-rail"] .builder-structured-list > .builder-entry,
.builder-cards[data-layout="section-cards-venue-address-panels"] .builder-structured-list > .builder-entry {
    display:flex; flex-direction:column; width:100%; max-width:none; min-width:0; margin:0; padding:0;
    border:1px solid currentColor; border-radius:.6rem; overflow:hidden; box-sizing:border-box;
}
.builder-cards[data-layout="section-cards-participation-choice-rail"] .builder-entry-copy,
.builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry-copy {
    display:flex; flex-direction:column; flex:1; gap:1rem; min-width:0; padding:clamp(1.25rem,2.5vw,2rem);
}
.builder-cards[data-layout="section-cards-participation-choice-rail"] .builder-entry h3,
.builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry h3 {
    margin:0; font-size:clamp(1.3rem,2vw,1.6rem); line-height:1.3; overflow-wrap:anywhere;
}
.builder-cards[data-layout="section-cards-participation-choice-rail"] .builder-entry .content-copy,
.builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry .content-copy {
    min-width:0; max-width:none; line-height:1.75; overflow-wrap:anywhere;
}
.builder-cards[data-layout="section-cards-participation-choice-rail"] .builder-entry-action,
.builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry-action {
    display:inline-flex; align-items:center; align-self:start; min-height:44px; max-width:100%;
    margin:0; box-sizing:border-box; white-space:normal; line-height:1.45; overflow-wrap:anywhere;
}
.builder-cards[data-layout="section-cards-participation-choice-rail"] .builder-entry-image,
.builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry-image {
    display:block; flex-shrink:0; width:100%; height:auto; aspect-ratio:16/9; object-fit:cover;
}

/* A partially visible action can gain keyboard focus without scrolling.
   Fit whole cards to the actual rail width, including at larger text sizes. */
.builder-cards[data-layout="section-cards-participation-choice-rail"] .builder-entry-action {
    align-self:stretch; justify-content:center; margin-block-start:auto; text-align:center; scroll-margin-inline:2.5rem;
}
@media (max-width:767px) {
    .builder-cards[data-layout="section-cards-participation-choice-rail"] :is(.builder-entry-copy,.builder-entry-action) {
        padding-inline:min(1.25rem,4vw);
    }
}
@media (min-width:768px) {
    .builder-cards[data-layout="section-cards-participation-choice-rail"] > .shell > .builder-structured-list {
        display:flex; flex-wrap:nowrap; gap:1.25rem; overflow-x:auto; overscroll-behavior-inline:contain;
        container:choice-list / inline-size; scroll-snap-type:x mandatory;
        padding:.5rem .25rem 1rem; scroll-padding-inline:.25rem;
    }
    .builder-cards[data-layout="section-cards-participation-choice-rail"] .builder-structured-list > .builder-entry {
        flex:0 0 100%; scroll-snap-align:start;
    }
    @container choice-list (min-width:40rem) {
        .builder-cards[data-layout="section-cards-participation-choice-rail"] .builder-structured-list > .builder-entry {
            flex-basis:calc((100% - 1.25rem) / 2);
        }
    }
    @container choice-list (min-width:60rem) {
        .builder-cards[data-layout="section-cards-participation-choice-rail"] .builder-structured-list > .builder-entry {
            flex-basis:calc((100% - 2.5rem) / 3);
        }
    }
}

/* The title, optional thumbnail and action stay together as the item's address. */
.builder-cards[data-layout="section-cards-venue-address-panels"] > .shell > .builder-structured-list {
    gap:1.75rem;
}
@media (min-width:960px) {
    .builder-cards[data-layout="section-cards-venue-address-panels"] .builder-structured-list > .builder-entry {
        display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1.7fr);
        grid-template-rows:min-content minmax(0,1fr);
        gap:1.25rem clamp(1.5rem,4vw,3rem); padding:clamp(1.25rem,2.5vw,2rem); border-radius:0;
    }
    .builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry-copy {
        display:contents;
    }
    .builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry h3 {
        grid-column:1; grid-row:1;
    }
    .builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry .content-copy {
        grid-column:2; grid-row:1/3; border-inline-start:1px solid currentColor; padding-inline-start:clamp(1.5rem,3vw,2.5rem);
    }
    .builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry-action {
        grid-column:1; grid-row:2; justify-self:start; align-self:start;
    }
    .builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry-image {
        grid-column:1; grid-row:2; max-width:5rem; aspect-ratio:1;
    }
    .builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry:has(> .builder-entry-image) .content-copy {
        grid-row:1/4;
    }
    .builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry:has(> .builder-entry-image) {
        grid-template-rows:min-content auto minmax(0,1fr);
    }
    .builder-cards[data-layout="section-cards-venue-address-panels"] .builder-entry:has(> .builder-entry-image) .builder-entry-action {
        grid-row:3;
    }
}

.builder-process[data-layout="section-process-repair-case-envelope"] > .shell > .builder-structured-list,
.builder-process[data-layout="section-process-borrowing-running-guide"] > .shell > .builder-structured-list,
.builder-process[data-layout="section-process-workshop-reading-steps"] > .shell > .builder-structured-list {
    display:block; min-width:0; margin:1.5rem 0 0; padding:0; list-style:none;
}
.builder-process[data-layout="section-process-repair-case-envelope"] .builder-structured-list > .builder-entry,
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-structured-list > .builder-entry,
.builder-process[data-layout="section-process-workshop-reading-steps"] .builder-structured-list > .builder-entry {
    min-width:0; width:100%; max-width:100%; margin:0; padding:0; border:0; border-radius:0;
    overflow:visible; background:transparent; box-sizing:border-box;
}
.builder-process[data-layout="section-process-repair-case-envelope"] .builder-entry-copy,
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry-copy,
.builder-process[data-layout="section-process-workshop-reading-steps"] .builder-entry-copy {
    min-width:0; max-width:none; padding:0;
}
.builder-process[data-layout="section-process-repair-case-envelope"] .builder-entry h3,
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry h3,
.builder-process[data-layout="section-process-workshop-reading-steps"] .builder-entry h3 {
    margin:0 0 .6rem; font-size:clamp(1.15rem,2.3vw,1.35rem); line-height:1.35; overflow-wrap:anywhere;
}
.builder-process[data-layout="section-process-repair-case-envelope"] .builder-entry .content-copy,
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry .content-copy,
.builder-process[data-layout="section-process-workshop-reading-steps"] .builder-entry .content-copy {
    min-width:0; max-width:none; line-height:1.75; overflow-wrap:anywhere;
}
.builder-process[data-layout="section-process-repair-case-envelope"] .builder-entry::before,
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry::before,
.builder-process[data-layout="section-process-workshop-reading-steps"] .builder-entry::before {
    min-width:0; margin:0; font-size:1.1rem; line-height:1.35; font-variant-numeric:tabular-nums;
}

/* The case opens and closes at full width; its work remains visibly inside it. */
.builder-process[data-layout="section-process-repair-case-envelope"] > .shell > .builder-structured-list {
    border:1px solid currentColor;
}
.builder-process[data-layout="section-process-repair-case-envelope"] .builder-structured-list > .builder-entry {
    display:grid; grid-template-columns:2.5rem minmax(0,1fr); gap:1rem; padding:1.25rem;
}
.builder-process[data-layout="section-process-repair-case-envelope"] .builder-entry:first-child {
    border-block-end:2px solid currentColor;
}
.builder-process[data-layout="section-process-repair-case-envelope"] .builder-entry:nth-child(n+2):not(:last-child) {
    width:auto; margin-inline:clamp(1rem,4vw,3rem); border-inline-start:2px solid currentColor;
}
.builder-process[data-layout="section-process-repair-case-envelope"] .builder-entry:last-child {
    border-block-start:2px solid currentColor;
}
@media (max-width:767px) {
    .builder-process[data-layout="section-process-repair-case-envelope"] .builder-structured-list > .builder-entry {
        grid-template-columns:minmax(0,1fr); gap:.5rem; padding:1rem .75rem;
    }
    .builder-process[data-layout="section-process-repair-case-envelope"] .builder-entry:nth-child(n+2):not(:last-child) {
        margin-inline:.5rem;
    }
}

/* Short ordered explanations share a reading passage, rather than equal-width cells. */
.builder-process[data-layout="section-process-borrowing-running-guide"] > .shell > .builder-structured-list {
    max-width:78ch; line-height:1.95;
}
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-structured-list > .builder-entry,
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry-copy,
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry .content-copy {
    display:inline;
}
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry h3 {
    display:inline; margin:0 .35em 0 0; font-size:1.07em; line-height:1.75;
}
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry::before {
    display:inline-block; margin-inline-end:.35em; font-size:1em;
}
.builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry + .builder-entry::before {
    margin-inline-start:1.1em;
}
@media (max-width:767px) {
    .builder-process[data-layout="section-process-borrowing-running-guide"] .builder-structured-list > .builder-entry {
        display:grid; grid-template-columns:minmax(0,1fr); gap:.5rem;
    }
    .builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry + .builder-entry {
        margin-block-start:1.25rem;
    }
    .builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry-copy,
    .builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry .content-copy {
        display:block;
    }
    .builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry h3 {
        display:block; margin:0 0 .5rem;
    }
    .builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry::before {
        margin:0;
    }
    .builder-process[data-layout="section-process-borrowing-running-guide"] .builder-entry + .builder-entry::before {
        margin-inline-start:0;
    }
}

/* A reading note returns beneath its step index instead of retaining an empty gutter. */
.builder-process[data-layout="section-process-workshop-reading-steps"] > .shell > .builder-structured-list {
    max-width:78ch; margin-inline:auto;
}
.builder-process[data-layout="section-process-workshop-reading-steps"] .builder-structured-list > .builder-entry {
    display:flow-root; padding-block:1.5rem; border-block-start:1px solid currentColor;
}
.builder-process[data-layout="section-process-workshop-reading-steps"] .builder-entry:first-child {
    border-block-start-width:2px;
}
.builder-process[data-layout="section-process-workshop-reading-steps"] .builder-entry-copy {
    display:block;
}
.builder-process[data-layout="section-process-workshop-reading-steps"] .builder-entry::before {
    float:inline-start; min-width:2ch; margin:.05rem 1.25rem .5rem 0;
    font-size:clamp(2.8rem,5vw,4rem); line-height:1; text-align:center;
}
@media (max-width:767px) {
    .builder-process[data-layout="section-process-workshop-reading-steps"] .builder-entry::before {
        float:none; display:block; min-width:0; margin:0 0 .75rem; font-size:2rem; text-align:start;
    }
}
CSS;
    }
}
