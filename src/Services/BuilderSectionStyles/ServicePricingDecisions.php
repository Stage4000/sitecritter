<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Quote-based comparisons using the existing pricing fields and source order. */
final class ServicePricingDecisions
{
    public static function css(): string
    {
        return <<<'CSS'
/* Works with the native pricing list and the opt-in Bootstrap row decoration. */
.builder-pricing[data-layout="section-pricing-scope-comparison"] > .shell > .builder-pricing-list,
.builder-pricing[data-layout="section-pricing-consultation-menu"] > .shell > .builder-pricing-list,
.builder-pricing[data-layout="section-pricing-bundle-and-support"] > .shell > .builder-pricing-list,
.builder-pricing[data-layout="section-pricing-engagement-ledger"] > .shell > .builder-pricing-list,
.builder-pricing[data-layout="section-pricing-quotation-sheet"] > .shell > .builder-pricing-list {
    display:grid;
    grid-template-columns:minmax(0,1fr);
    gap:1.25rem;
    padding:0;
    margin:1.75rem 0 0;
    min-width:0;
}
.builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-pricing-list > .builder-price-card,
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-pricing-list > .builder-price-card,
.builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-pricing-list > .builder-price-card,
.builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-pricing-list > .builder-price-card,
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-pricing-list > .builder-price-card {
    display:grid;
    grid-template-columns:minmax(0,1fr);
    align-content:start;
    gap:.85rem;
    width:auto;
    max-width:100%;
    min-width:0;
    margin:0;
    padding:clamp(1rem,2.5vw,1.75rem);
    border:1px solid currentColor;
    border-radius:0;
}
.builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-card > :where(h3,p,div,ul,a),
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-card > :where(h3,p,div,ul,a),
.builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card > :where(h3,p,div,ul,a),
.builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-card > :where(h3,p,div,ul,a),
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-card > :where(h3,p,div,ul,a) {
    min-width:0;
    max-width:100%;
    margin:0;
    overflow-wrap:anywhere;
}
.builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-value,
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-value,
.builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-value,
.builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-value,
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-value {
    font-size:clamp(1.2rem,2.3vw,1.75rem);
    line-height:1.25;
}
.builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-unit,
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-unit,
.builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-unit,
.builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-unit,
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-unit { line-height:1.5; }
.builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-badge,
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-badge,
.builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-badge,
.builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-badge,
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-badge {
    justify-self:start;
    font-size:.85rem;
    line-height:1.4;
    padding:.25rem .5rem;
    border:1px solid currentColor;
    border-radius:0;
}
.builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-features,
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-features,
.builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-features,
.builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-features,
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-features { padding-inline-start:1.2rem; line-height:1.6; }
.builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-action,
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-action,
.builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-action,
.builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-action,
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-action {
    min-height:44px;
    justify-self:start;
    align-self:end;
    white-space:normal;
    line-height:1.4;
    border-radius:.3rem;
}
.builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-pricing-list > .builder-price-card--featured,
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-pricing-list > .builder-price-card--featured,
.builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-pricing-list > .builder-price-card--featured,
.builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-pricing-list > .builder-price-card--featured,
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-pricing-list > .builder-price-card--featured { border-block-start-width:3px; }

/* Matrix: related fields align across offers, including lists and actions. */
.builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-card h3 { font-size:1.4rem; }
@media (min-width:768px) {
    .builder-pricing[data-layout="section-pricing-scope-comparison"] > .shell > .builder-pricing-list {
        grid-template-columns:repeat(3,minmax(0,1fr));
        column-gap:clamp(1rem,3vw,2rem);
        row-gap:.85rem;
    }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] > .shell > .builder-pricing-list:has(> .builder-price-card:nth-child(2):last-child) { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-pricing-list > .builder-price-card {
        display:contents;
        --spd-matrix-column:1;
        --spd-matrix-start:1;
    }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-card:nth-child(3n + 2) { --spd-matrix-column:2; }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-card:nth-child(3n) { --spd-matrix-column:3; }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-card:nth-child(n + 4) { --spd-matrix-start:9; }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-card > * { grid-column:var(--spd-matrix-column); }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-badge { grid-row:var(--spd-matrix-start); }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-card h3 {
        grid-row:calc(var(--spd-matrix-start) + 1);
        padding-block-end:.85rem;
        border-block-end:1px solid currentColor;
    }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-value { grid-row:calc(var(--spd-matrix-start) + 2); }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-unit { grid-row:calc(var(--spd-matrix-start) + 3); }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-card .content-copy { grid-row:calc(var(--spd-matrix-start) + 4); }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-features { grid-row:calc(var(--spd-matrix-start) + 5); list-style:none; padding:0; }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-features li { min-block-size:5rem; padding-block:.75rem; border-block-end:1px solid currentColor; }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-features li + li { margin:0; }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-action { grid-row:calc(var(--spd-matrix-start) + 6); }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-card--featured h3 { border-block-end-width:3px; }
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-card:only-child > * { grid-column:1 / -1; }
}
@media (min-width:1024px) {
    .builder-pricing[data-layout="section-pricing-scope-comparison"] .builder-price-features li { min-block-size:3.5rem; }
}

/* Menu: each consultation keeps its brief beside its commercial enquiry. */
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-pricing-list > .builder-price-card {
    border:0;
    border-block-start:1px solid currentColor;
    padding-inline:0;
    padding-block:1.25rem;
}
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-pricing-list > .builder-price-card--featured { border-block-start-width:3px; }
.builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-badge { border:0; padding:0; font-weight:400; }
@media (min-width:768px) {
    .builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-pricing-list > .builder-price-card {
        grid-template-columns:minmax(0,2fr) minmax(10rem,1fr);
        column-gap:clamp(1.5rem,5vw,4rem);
    }
    .builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-badge { grid-column:1 / -1; grid-row:1; }
    .builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-card h3 { grid-column:1; grid-row:2; }
    .builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-card .content-copy { grid-column:1; grid-row:3; }
    .builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-features { grid-column:1; grid-row:4; }
    .builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-value { grid-column:2; grid-row:2; }
    .builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-unit { grid-column:2; grid-row:3; }
    .builder-pricing[data-layout="section-pricing-consultation-menu"] .builder-price-action { grid-column:2; grid-row:4; }
}

/* Bundle: one combined scope spans beside two independent, narrower briefs. */
.builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:first-child h3 { font-size:clamp(1.5rem,3vw,2.15rem); }
@media (min-width:768px) {
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] > .shell > .builder-pricing-list { grid-template-columns:repeat(12,minmax(0,1fr)); }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-pricing-list > .builder-price-card { grid-column:span 4; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:first-child { grid-column:1 / 9; grid-row:1 / 3; align-content:start; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:nth-child(2) { grid-column:9 / -1; grid-row:1; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:nth-child(3) { grid-column:9 / -1; grid-row:2; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:first-child .builder-price-features { line-height:1.8; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:first-child .builder-price-features li + li { margin-block-start:.75rem; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:not(:first-child) { padding:1.1rem; gap:.55rem; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:not(:first-child) .builder-price-value { font-size:1.2rem; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:not(:first-child) :is(.builder-price-unit,.content-copy,.builder-price-features) { font-size:.95rem; line-height:1.5; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:not(:first-child) .builder-price-features li + li { margin-block-start:.35rem; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-price-card:only-child { grid-column:1 / -1; grid-row:auto; }
    .builder-pricing[data-layout="section-pricing-bundle-and-support"] .builder-pricing-list:has(> .builder-price-card:nth-child(2):last-child) > .builder-price-card:first-child { grid-row:1; }
}

/* Ledger: service, estimate basis, briefing details and action share tracks. */
.builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-value { font-size:1.2rem; }
@media (min-width:1024px) {
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] > .shell > .builder-pricing-list {
        grid-template-columns:minmax(0,3fr) minmax(0,2fr) minmax(0,5fr) minmax(0,2fr);
        column-gap:1.5rem;
        row-gap:.65rem;
    }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-pricing-list > .builder-price-card { display:contents; --spd-ledger-start:1; }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-card:nth-child(2) { --spd-ledger-start:4; }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-card:nth-child(3) { --spd-ledger-start:7; }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-card:nth-child(4) { --spd-ledger-start:10; }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-card:nth-child(5) { --spd-ledger-start:13; }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-card:nth-child(6) { --spd-ledger-start:16; }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-badge {
        grid-column:1 / -1;
        grid-row:var(--spd-ledger-start);
        padding-block-start:1.1rem;
        border-block-start:1px solid currentColor;
        border-inline:0;
        border-block-end:0;
        padding-inline:0;
        font-weight:400;
        justify-self:stretch;
    }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-card h3 { grid-column:1; grid-row:calc(var(--spd-ledger-start) + 1); }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-value { grid-column:2; grid-row:calc(var(--spd-ledger-start) + 1); }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-unit { grid-column:2; grid-row:calc(var(--spd-ledger-start) + 2); }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-card .content-copy { grid-column:3; grid-row:calc(var(--spd-ledger-start) + 1); }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-features { grid-column:3; grid-row:calc(var(--spd-ledger-start) + 2); }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-action { grid-column:4; grid-row:calc(var(--spd-ledger-start) + 1) / span 2; align-self:start; justify-self:stretch; }
    .builder-pricing[data-layout="section-pricing-engagement-ledger"] .builder-price-card--featured h3 { border-block-end:3px solid currentColor; padding-block-end:.5rem; }
}

/* Quotation sheet: scope/estimate header, itemized inclusions, action footer. */
.builder-pricing[data-layout="section-pricing-quotation-sheet"] > .shell > .builder-pricing-list { max-width:58rem; margin-inline:auto; }
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-card h3 { font-size:clamp(1.4rem,3vw,2rem); }
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-features { border-block-start:1px solid currentColor; padding-block-start:1.25rem; }
.builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-action { justify-self:stretch; }
@media (min-width:768px) {
    .builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-pricing-list > .builder-price-card { grid-template-columns:minmax(0,2fr) minmax(0,1fr); gap:1.25rem 2rem; }
    .builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-badge { grid-column:1 / -1; grid-row:1; }
    .builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-card h3 { grid-column:1; grid-row:2; }
    .builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-card .content-copy { grid-column:1; grid-row:3; }
    .builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-value { grid-column:2; grid-row:2; }
    .builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-unit { grid-column:2; grid-row:3; }
    .builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-features { grid-column:1 / -1; grid-row:4; columns:2; column-gap:2.5rem; }
    .builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-features li { break-inside:avoid; }
    .builder-pricing[data-layout="section-pricing-quotation-sheet"] .builder-price-action { grid-column:1 / -1; grid-row:5; }
}
CSS;
    }
}
