<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Historical quotation presentations; attribution and inspiration framing are authored fields. */
final class QuotationVoices
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-testimonials[data-layout="section-testimonials-source-ledger"] > .shell > .builder-structured-list,
.builder-testimonials[data-layout="section-testimonials-credit-wall"] > .shell > .builder-structured-list {
    display:grid; grid-template-columns:minmax(0,1fr); gap:0;
    margin:1.5rem 0 0; padding:0; min-width:0;
}
.builder-testimonials[data-layout="section-testimonials-source-ledger"] .builder-structured-list > .builder-entry,
.builder-testimonials[data-layout="section-testimonials-credit-wall"] .builder-structured-list > .builder-entry {
    display:grid; grid-template-columns:minmax(0,1fr); gap:1rem;
    width:auto; max-width:100%; min-width:0; margin:0;
    padding:1.5rem 0; border:0; border-block-start:1px solid currentColor; border-radius:0;
}
.builder-testimonials[data-layout="section-testimonials-source-ledger"] blockquote,
.builder-testimonials[data-layout="section-testimonials-credit-wall"] blockquote { margin:0; min-width:0; overflow-wrap:anywhere; }
.builder-testimonials[data-layout="section-testimonials-source-ledger"] blockquote p,
.builder-testimonials[data-layout="section-testimonials-credit-wall"] blockquote p { margin:0; font-size:clamp(1.25rem,2.6vw,2rem); line-height:1.4; }
.builder-testimonials[data-layout="section-testimonials-source-ledger"] figcaption,
.builder-testimonials[data-layout="section-testimonials-credit-wall"] figcaption { display:grid; align-content:start; gap:.4rem; min-width:0; line-height:1.5; overflow-wrap:anywhere; }
.builder-testimonials[data-layout="section-testimonials-source-ledger"] .builder-entry-image,
.builder-testimonials[data-layout="section-testimonials-credit-wall"] .builder-entry-image { width:4rem; height:4rem; max-width:100%; margin:0; object-fit:cover; border-radius:50%; }

/* The text and its source form a complete horizontal reading entry. */
@media (min-width:768px) {
    .builder-testimonials[data-layout="section-testimonials-source-ledger"] .builder-structured-list > .builder-entry { grid-template-columns:minmax(0,2fr) minmax(0,1fr); gap:1.5rem; }
    .builder-testimonials[data-layout="section-testimonials-source-ledger"] blockquote { grid-column:1; grid-row:1; }
    .builder-testimonials[data-layout="section-testimonials-source-ledger"] figcaption { grid-column:2; grid-row:1; border-inline-start:1px solid currentColor; padding-inline-start:1.25rem; }
    .builder-testimonials[data-layout="section-testimonials-source-ledger"] .builder-entry-image { grid-column:2; grid-row:2; margin-inline-start:1.25rem; }
}

/* Aligned quotations sit above their corresponding, continuous credit band. */
@media (min-width:768px) {
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] > .shell > .builder-structured-list { grid-template-columns:repeat(3,minmax(0,1fr)); }
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] .builder-structured-list > .builder-entry { display:contents; --qv-column:1; --qv-start:1; }
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] .builder-entry:nth-child(3n + 2) { --qv-column:2; }
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] .builder-entry:nth-child(3n) { --qv-column:3; }
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] .builder-entry:nth-child(n + 4) { --qv-start:4; }
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] blockquote { grid-column:var(--qv-column); grid-row:var(--qv-start); padding:1.5rem; border-inline-end:1px solid currentColor; }
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] .builder-entry:nth-child(3n) blockquote { border-inline-end:0; }
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] figcaption { grid-column:var(--qv-column); grid-row:calc(var(--qv-start) + 1); padding:1.25rem 1.5rem; border-block:1px solid currentColor; }
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] .builder-entry-image { grid-column:var(--qv-column); grid-row:calc(var(--qv-start) + 2); margin:1rem 1.5rem; }
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] .builder-structured-list:has(> .builder-entry:nth-child(2):last-child) { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .builder-testimonials[data-layout="section-testimonials-credit-wall"] .builder-entry:only-child > * { grid-column:1 / -1; }
}
CSS;
    }
}
