<?php

declare(strict_types=1);

namespace App\Services;

/** Structural public styles for the first independent catalog designs. */
final class BuilderCatalogLayouts
{
    public static function css(): string
    {
        return <<<'CSS'
        .builder-facts[data-layout="ledger"] .builder-fact-list { display:block; border-block-start:1px solid currentColor; }
        .builder-facts[data-layout="ledger"] .builder-fact-list li { border:0; border-block-end:1px solid currentColor; border-radius:0; display:grid; gap:.45rem; padding-block:1rem; }
        .builder-facts[data-layout="ledger"] .builder-fact-list li strong { font-size:1.1rem; }
        .builder-facts[data-layout="ledger"] .builder-fact-list li span { margin:0; }
        .builder-process[data-layout="timeline"] .builder-structured-list { grid-template-columns:minmax(0,1fr); gap:0; margin-inline-start:2.75rem; border-inline-start:2px solid currentColor; }
        .builder-process[data-layout="timeline"] .builder-entry { margin-inline-start:1rem; position:relative; overflow:visible; border:0; border-radius:0; padding:0 0 2rem; min-height:4rem; }
        .builder-process[data-layout="timeline"] .builder-entry::before { position:absolute; inset-inline-end:calc(100% + 1.5rem); inset-block-start:0; margin:0; font-size:1.25rem; font-variant-numeric:tabular-nums; white-space:nowrap; }
        .builder-process[data-layout="timeline"] .builder-entry-copy { padding:0; }
        .builder-process[data-layout="timeline"][data-spacing="roomy"] .builder-entry:last-child { padding-block-end:0; }
        @media (min-width:54rem) {
            .builder-process[data-layout="timeline"][data-spacing="roomy"] > .shell:has(>h2) {
                display:grid;
                grid-template-columns:minmax(0,4fr) minmax(0,6fr);
                gap:clamp(2rem,6vw,6rem);
                align-items:start;
            }
            .builder-process[data-layout="timeline"][data-spacing="roomy"] .shell>h2 {
                font-size:clamp(2.5rem,4.2vw,4.5rem);
                letter-spacing:-.045em;
                line-height:1.07;
                text-wrap:balance;
            }
            .builder-process[data-layout="timeline"][data-spacing="roomy"] .builder-structured-list { margin-block:0; }
            .builder-process[data-layout="timeline"][data-spacing="roomy"] .builder-entry { margin-inline-start:1.65rem; }
            .builder-process[data-layout="timeline"][data-spacing="roomy"] .builder-entry::before { inset-inline-end:calc(100% + 2.4rem); }
            .builder-process[data-layout="timeline"][data-spacing="roomy"] .builder-entry-copy h3 { font-size:1.4rem; }
        }
        .builder-facts:is([data-layout="property-stripe"],[data-layout="ledger"])[data-spacing="roomy"] h2,
        .builder-cta:is([data-layout="repair-callout"],[data-layout="action-ticket"])[data-spacing="roomy"] h2 {
            max-width:20ch;
            letter-spacing:-.04em;
            font-size:clamp(1.9rem,4vw,3.75rem);
            line-height:1.08;
            text-wrap:balance;
        }
        .builder-cta:is([data-layout="repair-callout"],[data-layout="action-ticket"])[data-spacing="roomy"] > .shell {
            box-sizing:border-box;
            width:calc(100% - 2.5rem);
            max-width:65rem;
        }
        .builder-cta[data-layout="repair-callout"][data-spacing="roomy"] > .shell {
            padding-inline-end:0;
            border-inline-start-width:.25rem;
        }
        @media (min-width:54rem) {
            .builder-cta[data-layout="repair-callout"][data-spacing="roomy"] > .shell:has(> .builder-cta-button) {
                grid-template-columns:minmax(0,2fr) minmax(0,1fr);
            }
            .builder-cta[data-layout="repair-callout"][data-spacing="roomy"] .builder-cta-button {
                justify-self:end;
                padding:1.15rem 1.75rem;
            }
        }
        .builder-facts[data-layout="property-stripe"][data-spacing="roomy"] .builder-fact-list {
            border-width:1px;
            margin-block:clamp(1.4rem,4vw,3.5rem) 0;
        }
        .builder-facts[data-layout="property-stripe"][data-spacing="roomy"] .builder-fact-list li {
            display:flex;
            flex-direction:column;
            justify-content:center;
            gap:.65rem;
            padding:clamp(1.25rem,2.8vw,3rem);
        }
        .builder-facts[data-layout="property-stripe"][data-spacing="roomy"] .builder-fact-list span {
            order:-1;
            margin:0;
            font-size:.9rem;
            letter-spacing:.035em;
        }
        .builder-facts[data-layout="property-stripe"][data-spacing="roomy"] .builder-fact-list strong {
            font-size:clamp(1.25rem,2.4vw,2rem);
            line-height:1.12;
            letter-spacing:-.02em;
        }
        @media (min-width:54rem) {
            .builder-facts[data-layout="ledger"][data-spacing="roomy"] > .shell:has(>h2) {
                display:grid;
                grid-template-columns:minmax(0,4fr) minmax(0,6fr);
                gap:clamp(2rem,6vw,6rem);
            }
            .builder-facts[data-layout="ledger"][data-spacing="roomy"] .builder-fact-list { margin-block:0; }
            .builder-facts[data-layout="ledger"][data-spacing="roomy"] .builder-fact-list li {
                grid-template-columns:minmax(0,3fr) minmax(0,2fr);
                padding-inline:0;
            }
        }
        .builder-cards[data-layout="featured-deck"] .builder-structured-list { grid-template-columns:minmax(0,1fr); gap:1.25rem; }
        .builder-cards[data-layout="featured-deck"] .builder-entry:first-child { border-width:2px; }
        .builder-cards[data-layout="featured-deck"] .builder-entry:first-child h3 { font-size:clamp(1.5rem,4vw,2.4rem); }
        @media (min-width: 44rem) {
            .builder-facts[data-layout="ledger"] .builder-fact-list li { grid-template-columns:minmax(0,1fr) minmax(0,2fr); }
            .builder-cards[data-layout="featured-deck"] .builder-structured-list { grid-template-columns:repeat(2,minmax(0,1fr)); }
            .builder-cards[data-layout="featured-deck"] .builder-entry:first-child { grid-column:1/-1; }
        }
        .builder-faq[data-layout="policy-sidebar"] > .shell { display:grid; gap:1.25rem; align-items:start; }
        .builder-faq[data-layout="policy-sidebar"] .builder-faq-entries { border-block-start:2px solid currentColor; gap:0; }
        .builder-faq[data-layout="policy-sidebar"] details { border:0; border-block-end:1px solid currentColor; border-radius:0; padding-inline:0; }
        [data-builder-block][data-layout="editorial-columns"] .content-copy { max-width:none; }
        .builder-cta[data-layout="action-ticket"] > .shell { padding:clamp(1rem,4vw,2rem); border:1px solid currentColor; border-radius:1rem; }
        .builder-cta[data-layout="action-ticket"] .builder-cta-button { border-block-start:1px dashed currentColor; justify-content:center; width:100%; box-sizing:border-box; }
        @media (min-width: 48rem) {
            .builder-faq[data-layout="policy-sidebar"] > .shell { grid-template-columns:minmax(0,1fr) minmax(0,2fr); gap:clamp(2rem,6vw,5rem); }
            [data-builder-block][data-layout="editorial-columns"] .content-copy { column-count:2; column-gap:clamp(2rem,6vw,4rem); column-rule:1px solid currentColor; }
            .builder-cta[data-layout="action-ticket"] > .shell:has(> .builder-cta-button) { grid-template-columns:minmax(0,3fr) minmax(0,2fr); }
            .builder-cta[data-layout="action-ticket"] .builder-cta-button { border-block-start:0; border-inline-start:1px dashed currentColor; min-height:5rem; }
        }
        .builder-cards[data-layout="service-matrix"] .builder-structured-list { border-block:1px solid currentColor; gap:0; }
        .builder-cards[data-layout="service-matrix"] .builder-entry { border:0; border-radius:0; }
        .builder-cards[data-layout="service-matrix"] .builder-entry + .builder-entry { border-block-start:1px solid currentColor; }
        .builder-facts[data-layout="property-stripe"] .builder-fact-list { gap:0; border-block:2px solid currentColor; }
        .builder-facts[data-layout="property-stripe"] .builder-fact-list li { border:0; border-radius:0; }
        .builder-facts[data-layout="property-stripe"] .builder-fact-list li + li { border-block-start:1px solid currentColor; }
        .builder-process[data-layout="training-circuit"] .builder-structured-list { gap:.75rem; }
        .builder-process[data-layout="training-circuit"] .builder-entry { display:grid; grid-template-columns:minmax(2rem,auto) minmax(0,1fr); }
        .builder-process[data-layout="training-circuit"] .builder-entry::before { border:1px solid currentColor; border-radius:50%; line-height:2rem; min-width:2rem; text-align:center; }
        [data-builder-block][data-layout="menu-index"] .feature-list { list-style: none; padding:0; counter-reset: menu-part; gap:0; }
        [data-builder-block][data-layout="menu-index"] .feature-list li { counter-increment: menu-part; border-block-end:1px dotted currentColor; display:grid; grid-template-columns:2rem minmax(0,1fr); gap:.75rem; padding-block:.75rem; }
        [data-builder-block][data-layout="menu-index"] .feature-list li::before { content:counter(menu-part,decimal-leading-zero); font-variant-numeric:tabular-nums; }
        .builder-cta[data-layout="repair-callout"] > .shell { border-inline-start:.5rem solid currentColor; padding-inline-start:clamp(1rem,4vw,2.5rem); }
        .builder-cta[data-layout="repair-callout"] .builder-block-copy { max-width:45ch; }
        @media (min-width:48rem) {
            .builder-cards[data-layout="service-matrix"] .builder-entry-copy { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,2fr); gap:.75rem 1.5rem; }
            .builder-cards[data-layout="service-matrix"] .builder-entry-action { grid-column:2; justify-self:start; }
            .builder-facts[data-layout="property-stripe"] .builder-fact-list { grid-template-columns:repeat(3,minmax(0,1fr)); }
            .builder-facts[data-layout="property-stripe"] .builder-fact-list li + li { border-block-start:0; border-inline-start:1px solid currentColor; }
            .builder-process[data-layout="training-circuit"] .builder-structured-list { grid-template-columns:repeat(3,minmax(0,1fr)); }
            .builder-process[data-layout="training-circuit"] .builder-entry { grid-template-columns:minmax(0,1fr); justify-items:start; }
        }
        /* A roomy process reads as one numbered route. Collapse on the
           section width so the editor and a narrow visitor page agree. */
        .builder-process[data-layout="training-circuit"][data-spacing="roomy"] {
            container:process-route / inline-size;
        }
        .builder-process[data-layout="training-circuit"][data-spacing="roomy"] h2 {
            font-size:var(--sc-text-heading-size,clamp(1.8rem,4cqi,3.25rem));
            letter-spacing:-.035em;
            line-height:1.1;
        }
        .builder-process[data-layout="training-circuit"][data-spacing="roomy"] .builder-structured-list {
            grid-template-columns:minmax(0,1fr);
            gap:0;
            margin-block-start:clamp(1.5rem,3cqi,2.5rem);
        }
        .builder-process[data-layout="training-circuit"][data-spacing="roomy"] .builder-entry {
            border:0;
            border-radius:0;
            border-block-start:2px solid;
            min-width:0;
            padding:1.2rem 0;
            grid-template-columns:auto minmax(0,1fr);
            gap:1.2rem;
            align-content:start;
        }
        .builder-process[data-layout="training-circuit"][data-spacing="roomy"] .builder-entry::before {
            border:0;
            border-radius:0;
            background:var(--accent);
            color:var(--accent-text);
            clip-path:polygon(0 0,100% 0,calc(100% - .65rem) 100%,0 100%);
            font-size:1.125rem;
            font-weight:800;
            font-variant-numeric:tabular-nums;
            padding:.125rem 1.125rem .125rem .5rem;
            min-width:2ch;
        }
        .builder-process[data-layout="training-circuit"][data-spacing="roomy"] h3 {
            font-size:clamp(1.25rem,2.25cqi,1.5rem);
            letter-spacing:-.02em;
        }
        @container process-route (max-width:19.99em) {
            .builder-process[data-layout="training-circuit"][data-spacing="roomy"] .builder-entry {
                grid-template-columns:minmax(0,1fr);
                justify-items:start;
                gap:.75rem;
            }
        }
        @container process-route (min-width:56em) {
            .builder-process[data-layout="training-circuit"][data-spacing="roomy"] .builder-structured-list {
                grid-template-columns:repeat(3,minmax(0,1fr));
            }
            .builder-process[data-layout="training-circuit"][data-spacing="roomy"] .builder-entry {
                grid-template-columns:minmax(0,1fr);
                justify-items:start;
                padding-block:0;
                padding-inline-end:clamp(1.5rem,4cqi,3.5rem);
            }
        }
CSS;
    }
}
