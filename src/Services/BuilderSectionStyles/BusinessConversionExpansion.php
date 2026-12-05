<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Authored proposal hierarchies using the existing editable pricing schema. */
final class BusinessConversionExpansion
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]){container-type:inline-size}
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]) > .shell > .builder-pricing-list{display:grid;grid-template-columns:minmax(0,1fr);gap:2rem;margin:2rem 0 0;padding:0;min-width:0}
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]) .builder-price-card{display:grid;grid-template-columns:minmax(0,1fr);gap:1.1rem;width:100%;max-width:100%;min-width:0;margin:0;padding:clamp(1.2rem,3vw,2rem);border:1px solid currentColor;border-radius:0;background:transparent}
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]) .builder-price-card > *{min-width:0;max-width:100%;margin:0;overflow-wrap:anywhere}
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]) .builder-price-card h3{font-size:clamp(1.4rem,2.6vw,2rem);line-height:1.25}
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]) .builder-price-value{font-size:clamp(1.25rem,2.4vw,1.7rem);line-height:1.3}
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]) .builder-price-badge{justify-self:start;align-self:start;padding:0;border:0;border-radius:0;font-size:.9rem;font-weight:700;line-height:1.5}
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]) .content-copy{line-height:1.8;max-width:none}
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]) .builder-price-features{padding-inline-start:1.2rem;line-height:1.65}
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]) .builder-price-action{display:inline-flex;align-items:center;justify-content:center;justify-self:start;min-height:44px;max-width:100%;width:auto;margin:0;padding:.85rem 1.1rem;line-height:1.45;white-space:normal;box-sizing:border-box;text-align:center;background:var(--accent);color:var(--accent-text)}
.builder-pricing:is([data-layout="section-pricing-hosting-notebook"],[data-layout="section-pricing-software-purchase-brief"],[data-layout="section-pricing-property-instruction-strip"],[data-layout="section-pricing-deliverable-canvas"]) .builder-price-action:focus-visible{outline:3px solid var(--builder-ink,currentColor);outline-offset:4px}

/* The occasion and commercial reference stay in a notebook margin. */
.builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-card{border:0;border-block:1px solid currentColor;padding-inline:0}
.builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-card > .builder-price-action{justify-self:stretch;border-radius:0}
@container(min-width:52em){
 .builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-card{grid-template-columns:minmax(0,1fr) minmax(0,2fr);column-gap:2rem;align-items:start}
 .builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-badge{grid-column:1;grid-row:1}
 .builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-card h3{grid-column:1;grid-row:2}
 .builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-value{grid-column:1;grid-row:3}
 .builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-unit{grid-column:1;grid-row:4}
 .builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-card > .content-copy{grid-column:2;grid-row:1/3;border-inline-start:1px solid currentColor;padding-inline-start:2rem}
 .builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-features{grid-column:2;grid-row:3/5;columns:2;column-gap:2rem;margin-inline-start:2rem}
 .builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-features li{break-inside:avoid}
 .builder-pricing[data-layout="section-pricing-hosting-notebook"] .builder-price-action{grid-column:1/-1;grid-row:5}
}

/* Need, scope and commercial decision are three separately readable zones. */
.builder-pricing[data-layout="section-pricing-software-purchase-brief"] .builder-price-card{border-block-width:3px;border-inline:0;padding-inline:0}
@container(min-width:60em){
 .builder-pricing[data-layout="section-pricing-software-purchase-brief"] .builder-price-card{grid-template-columns:minmax(0,1.15fr) minmax(0,1.3fr) minmax(0,1fr);gap:1.2rem 2rem;align-items:start}
 .builder-pricing[data-layout="section-pricing-software-purchase-brief"] .builder-price-badge{grid-column:1/-1;grid-row:1}
 .builder-pricing[data-layout="section-pricing-software-purchase-brief"] .builder-price-card h3{grid-column:1/-1;grid-row:2;padding-block-end:1rem;border-block-end:1px solid currentColor}
 .builder-pricing[data-layout="section-pricing-software-purchase-brief"] .builder-price-card > .content-copy{grid-column:1;grid-row:3/6}
 .builder-pricing[data-layout="section-pricing-software-purchase-brief"] .builder-price-features{grid-column:2;grid-row:3/6;border-inline:1px solid currentColor;padding:0 1.5rem 0 2.5rem}
 .builder-pricing[data-layout="section-pricing-software-purchase-brief"] .builder-price-value{grid-column:3;grid-row:3}
 .builder-pricing[data-layout="section-pricing-software-purchase-brief"] .builder-price-unit{grid-column:3;grid-row:4}
 .builder-pricing[data-layout="section-pricing-software-purchase-brief"] .builder-price-action{grid-column:3;grid-row:5}
}

/* A preparation checklist ends in a shared terms-and-enquiry strip. */
.builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-card{border:0;padding:0}
.builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-features{list-style:none;padding:0;border-block-start:1px solid currentColor}
.builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-features li{margin:0;padding:1rem 0;border-block-end:1px solid currentColor}
.builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-badge{grid-row:1}
.builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-card h3{grid-row:2}
.builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-card > .content-copy{grid-row:3}
.builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-features{grid-row:4}
.builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-value{grid-row:5;padding-block-start:.75rem}
.builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-unit{grid-row:6}
.builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-action{grid-row:7}
@container(min-width:48em){
 .builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-card{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}
 .builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-card > :is(.builder-price-badge,h3,.content-copy,.builder-price-features){grid-column:1/-1}
 .builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-value{grid-column:1;grid-row:5;align-self:end}
 .builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-unit{grid-column:1;grid-row:6}
 .builder-pricing[data-layout="section-pricing-property-instruction-strip"] .builder-price-action{grid-column:2;grid-row:5/7;align-self:center;justify-self:end}
}

/* The handover occupies the canvas; its named commission signs the footer. */
.builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-card{padding:clamp(1.25rem,3vw,2rem);border-block-width:2px}
.builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-card > .content-copy{order:0}
.builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-badge{order:1;margin-block-start:.5rem}
.builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-features{order:2;display:grid;gap:0;margin:0;padding:0;list-style:none;border-block-end:1px solid currentColor}
.builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-features li{margin:0;padding:1rem 0;border-block-start:1px solid currentColor}
.builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-card h3{order:3}
.builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-value{order:4}
.builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-unit{order:5}
.builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-action{order:6}
@container(min-width:56em){
 .builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-card{grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(0,1fr);column-gap:2rem}
 .builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-card > .content-copy{grid-column:1/-1;grid-row:1}
 .builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-badge{grid-column:1/-1;grid-row:2}
 .builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-features{grid-column:1/-1;grid-row:3;grid-template-columns:minmax(0,1fr) minmax(0,1fr);column-gap:2rem}
 .builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-card h3{grid-column:1;grid-row:4/6;align-self:center}
 .builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-value{grid-column:2;grid-row:4}
 .builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-unit{grid-column:2;grid-row:5}
 .builder-pricing[data-layout="section-pricing-deliverable-canvas"] .builder-price-action{grid-column:3;grid-row:4/6;align-self:center}
}
CSS;
    }
}
