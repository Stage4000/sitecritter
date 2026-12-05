<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Decision relationships within existing typed cards; no new renderer markup. */
final class VisitorDecisionCards
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-cards[data-layout="section-cards-comparison-bench"] > .shell > .builder-structured-list,
.builder-cards[data-layout="section-cards-library-route-hub"] > .shell > .builder-structured-list,
.builder-cards[data-layout="section-cards-visit-enquiry-register"] > .shell > .builder-structured-list {
    margin:1.5rem 0 0; padding:0;
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-structured-list > .builder-entry,
.builder-cards[data-layout="section-cards-library-route-hub"] .builder-structured-list > .builder-entry,
.builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-structured-list > .builder-entry {
    width:100%; max-width:none; min-width:0; margin:0; padding:0; box-sizing:border-box;
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry h3,
.builder-cards[data-layout="section-cards-library-route-hub"] .builder-entry h3,
.builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry h3 {
    margin:0; line-height:1.25;
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry .content-copy,
.builder-cards[data-layout="section-cards-library-route-hub"] .builder-entry .content-copy,
.builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry .content-copy {
    min-width:0; max-width:none; line-height:1.7;
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry-action,
.builder-cards[data-layout="section-cards-library-route-hub"] .builder-entry-action,
.builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry-action {
    display:inline-flex; align-items:center; min-height:44px; max-width:100%;
    margin:0; white-space:normal; box-sizing:border-box; justify-self:start;
}

/* A comparison bench shares title, explanation and action tracks across options. */
.builder-cards[data-layout="section-cards-comparison-bench"] > .shell > h2 {
    max-width:28ch;
}
.builder-cards[data-layout="section-cards-comparison-bench"] > .shell > .builder-structured-list {
    display:grid; grid-template-columns:minmax(0,1fr); gap:0;
    border-block:2px solid currentColor;
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-structured-list > .builder-entry {
    position:relative; display:grid; grid-template-rows:auto 1fr auto; grid-row:span 3;
    border:0; border-radius:0; overflow:visible;
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry + .builder-entry {
    border-block-start:1px solid currentColor;
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry-copy {
    display:contents;
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry h3 {
    grid-row:1; padding:1.25rem; font-size:clamp(1.25rem,2.2vw,1.6rem);
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry .content-copy {
    grid-row:2; padding:1.25rem; border-block-start:1px solid currentColor;
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry-action {
    grid-row:3; margin:1.25rem; max-width:calc(100% - 2.5rem);
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry-image {
    position:absolute; inset-block-start:1.25rem; inset-inline-end:1.25rem;
    width:4.75rem; height:4.75rem; aspect-ratio:1; object-fit:cover; border-radius:.25rem;
}
.builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry:has(> .builder-entry-image) h3 {
    padding-inline-end:7.25rem; min-height:7.25rem;
}
@supports (grid-template-rows:subgrid) {
    .builder-cards[data-layout="section-cards-comparison-bench"] .builder-structured-list > .builder-entry {
        grid-template-rows:subgrid;
    }
}
@media (min-width:768px) {
    .builder-cards[data-layout="section-cards-comparison-bench"] > .shell > .builder-structured-list {
        grid-template-columns:repeat(3,minmax(0,1fr));
    }
    .builder-cards[data-layout="section-cards-comparison-bench"] .builder-entry + .builder-entry {
        border-block-start:0; border-inline-start:1px solid currentColor;
    }
}

/* The actual section question becomes a hub; no card is an artificial lead. */
.builder-cards[data-layout="section-cards-library-route-hub"] > .shell > h2 {
    max-width:24ch;
}
.builder-cards[data-layout="section-cards-library-route-hub"] > .shell > .builder-structured-list {
    display:grid; grid-template-columns:minmax(0,1fr); gap:1.25rem;
}
.builder-cards[data-layout="section-cards-library-route-hub"] .builder-entry {
    border:1px solid currentColor; border-radius:.5rem; overflow:hidden;
}
.builder-cards[data-layout="section-cards-library-route-hub"] .builder-entry-copy {
    display:grid; gap:.85rem; padding:1.25rem; align-content:start;
}
.builder-cards[data-layout="section-cards-library-route-hub"] .builder-entry h3 {
    font-size:1.4rem;
}
.builder-cards[data-layout="section-cards-library-route-hub"] .builder-entry-action {
    background:transparent; color:inherit; border:0; border-radius:0; padding:.2rem 0;
    text-decoration:underline; text-underline-offset:.3em;
}
.builder-cards[data-layout="section-cards-library-route-hub"] .builder-entry-image {
    width:100%; height:auto; aspect-ratio:16/9; object-fit:cover;
}
@media (min-width:768px) {
    .builder-cards[data-layout="section-cards-library-route-hub"] > .shell > .builder-structured-list {
        grid-template-columns:repeat(2,minmax(0,1fr));
    }
}
@media (min-width:1100px) {
    .builder-cards[data-layout="section-cards-library-route-hub"] > .shell {
        display:grid; grid-template-columns:minmax(0,1fr) minmax(10rem,.8fr) minmax(0,1fr);
        gap:1.5rem; align-items:stretch;
    }
    .builder-cards[data-layout="section-cards-library-route-hub"] > .shell > h2 {
        grid-column:2; grid-row:1/3; align-self:center; max-width:none; margin:0;
        padding-block:2rem; border-block:2px solid currentColor; text-align:center;
        font-size:clamp(1.8rem,3vw,2.4rem); line-height:1.16;
    }
    .builder-cards[data-layout="section-cards-library-route-hub"] > .shell > .builder-structured-list {
        display:contents;
    }
    .builder-cards[data-layout="section-cards-library-route-hub"] .builder-structured-list > .builder-entry:nth-child(4n + 1) {
        grid-column:1; grid-row:auto;
    }
    .builder-cards[data-layout="section-cards-library-route-hub"] .builder-structured-list > .builder-entry:nth-child(4n + 2) {
        grid-column:3; grid-row:auto;
    }
    .builder-cards[data-layout="section-cards-library-route-hub"] .builder-structured-list > .builder-entry:nth-child(4n + 3) {
        grid-column:1; grid-row:auto;
    }
    .builder-cards[data-layout="section-cards-library-route-hub"] .builder-structured-list > .builder-entry:nth-child(4n) {
        grid-column:3; grid-row:auto;
    }
}

/* A subject/action register keeps the preparation note below the routing band. */
.builder-cards[data-layout="section-cards-visit-enquiry-register"] > .shell > h2 {
    max-width:30ch;
}
.builder-cards[data-layout="section-cards-visit-enquiry-register"] > .shell > .builder-structured-list {
    display:grid; grid-template-columns:minmax(0,1fr); gap:0;
    border-block-start:2px solid currentColor;
}
.builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-structured-list > .builder-entry {
    border:0; border-block-end:1px solid currentColor; border-radius:0; overflow:visible;
}
.builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry-copy {
    display:grid; gap:1rem; padding:1.25rem 0;
}
.builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry h3 {
    font-size:clamp(1.4rem,2.8vw,1.8rem);
}
.builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry-image {
    width:100%; height:auto; aspect-ratio:16/7; object-fit:cover; margin-block-start:1.25rem;
}
@media (min-width:768px) {
    .builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-structured-list > .builder-entry {
        display:grid; grid-template-columns:minmax(0,1fr) minmax(0,max-content);
        gap:1rem 2rem; padding-block:1.5rem;
    }
    .builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry-copy {
        display:contents;
    }
    .builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry h3 {
        grid-column:1; grid-row:1; align-self:center;
    }
    .builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry-action {
        grid-column:2; grid-row:1; align-self:center; justify-self:end;
    }
    .builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry .content-copy {
        grid-column:1/-1; grid-row:2; padding-block-start:1rem; border-block-start:1px solid currentColor;
    }
    .builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry:has(> .builder-entry-image) {
        grid-template-columns:7rem minmax(0,1fr) minmax(0,max-content);
    }
    .builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry:has(> .builder-entry-image) h3 {
        grid-column:1/3;
    }
    .builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry:has(> .builder-entry-image) .builder-entry-action {
        grid-column:3;
    }
    .builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry:has(> .builder-entry-image) .content-copy {
        grid-column:2/4;
    }
    .builder-cards[data-layout="section-cards-visit-enquiry-register"] .builder-entry-image {
        grid-column:1; grid-row:2; width:7rem; height:7rem; aspect-ratio:1; margin:0;
    }
}
CSS;
    }
}
