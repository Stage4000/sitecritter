<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Commercial scope relationships within the existing editable pricing fields. */
final class OfferDecisions
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]){container-type:inline-size}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) > .shell > .builder-pricing-list{display:grid;grid-template-columns:minmax(0,1fr);gap:1.75rem;margin:2rem 0 0;padding:0;min-width:0}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) .builder-price-card{display:grid;grid-template-columns:minmax(0,1fr);align-content:start;gap:1rem;width:100%;max-width:100%;min-width:0;margin:0;padding:clamp(1.2rem,3vw,2rem);border:1px solid currentColor;border-radius:0;background:transparent}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) .builder-price-card > *{min-width:0;max-width:100%;margin:0;overflow-wrap:anywhere}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) .builder-price-card h3{font-size:clamp(1.35rem,2.5vw,1.85rem);line-height:1.3}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) .builder-price-value{font-size:clamp(1.15rem,2vw,1.5rem);line-height:1.35}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) .builder-price-unit{font-size:1rem;line-height:1.5}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) .builder-price-badge{justify-self:start;align-self:start;padding:0;border:0;border-radius:0;font-size:.9rem;font-weight:700;line-height:1.5}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) .content-copy{max-width:none;line-height:1.8}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) .builder-price-features{padding-inline-start:1.2rem;line-height:1.65}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) .builder-price-action{display:inline-flex;align-items:center;justify-content:center;justify-self:start;min-height:44px;max-width:100%;width:auto;margin:0;padding:.8rem 1.1rem;line-height:1.45;white-space:normal;box-sizing:border-box;text-align:center;background:var(--accent);color:var(--accent-text)}
.builder-pricing:is([data-layout="section-pricing-agency-foundation-routes"],[data-layout="section-pricing-catalog-acceptance-board"],[data-layout="section-pricing-home-work-record"],[data-layout="section-pricing-software-commission-folio"]) .builder-price-action:focus-visible{outline:3px solid var(--builder-ink,currentColor);outline-offset:4px}

/* A separately commissioned foundation precedes two alternative delivery relationships. */
.builder-pricing[data-layout="section-pricing-agency-foundation-routes"] .builder-price-card:first-child{border-block-width:3px}
@container(min-width:56em){
 .builder-pricing[data-layout="section-pricing-agency-foundation-routes"] > .shell > .builder-pricing-list{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:1.75rem}
 .builder-pricing[data-layout="section-pricing-agency-foundation-routes"] .builder-price-card:first-child{grid-column:1/-1;grid-template-columns:minmax(0,1fr) minmax(0,1.5fr) minmax(0,1fr);column-gap:2rem}
 .builder-pricing[data-layout="section-pricing-agency-foundation-routes"] .builder-price-card:first-child .builder-price-badge{grid-column:1;grid-row:1}
 .builder-pricing[data-layout="section-pricing-agency-foundation-routes"] .builder-price-card:first-child h3{grid-column:1;grid-row:2/5}
 .builder-pricing[data-layout="section-pricing-agency-foundation-routes"] .builder-price-card:first-child .content-copy{grid-column:2;grid-row:1/3}
 .builder-pricing[data-layout="section-pricing-agency-foundation-routes"] .builder-price-card:first-child .builder-price-features{grid-column:2;grid-row:3/5}
 .builder-pricing[data-layout="section-pricing-agency-foundation-routes"] .builder-price-card:first-child .builder-price-value{grid-column:3;grid-row:1}
 .builder-pricing[data-layout="section-pricing-agency-foundation-routes"] .builder-price-card:first-child .builder-price-unit{grid-column:3;grid-row:2}
 .builder-pricing[data-layout="section-pricing-agency-foundation-routes"] .builder-price-card:first-child .builder-price-action{grid-column:3;grid-row:3/5;align-self:start}
 .builder-pricing[data-layout="section-pricing-agency-foundation-routes"] .builder-price-card:not(:first-child) .builder-price-action{align-self:end;margin-block-start:.5rem}
}

/* Input, output and acceptance are three actual authored inclusion fields. */
.builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-card{border:0;border-block-start:2px solid currentColor;padding-inline:0}
.builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-features{list-style:none;padding:0;display:grid;grid-template-columns:minmax(0,1fr);gap:0;border:1px solid currentColor}
.builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-features li{margin:0;padding:1rem}
.builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-features li+li{border-block-start:1px solid currentColor}
@container(min-width:56em){
 .builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-card{grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(0,1fr);gap:1rem 2rem}
 .builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-badge{grid-column:1;grid-row:1}
 .builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-card h3{grid-column:1;grid-row:2}
 .builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-card > .content-copy{grid-column:2/-1;grid-row:1/3;align-self:center}
 .builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-features{grid-column:1/-1;grid-row:3;grid-template-columns:repeat(3,minmax(0,1fr))}
 .builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-features li+li{border-block-start:0;border-inline-start:1px solid currentColor}
 .builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-value{grid-column:1;grid-row:4}
 .builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-unit{grid-column:2;grid-row:4;align-self:center}
 .builder-pricing[data-layout="section-pricing-catalog-acceptance-board"] .builder-price-action{grid-column:3;grid-row:4;align-self:center;justify-self:end}
}

/* A continuous stage margin keeps each quotation with its own decision. */
.builder-pricing[data-layout="section-pricing-home-work-record"] > .shell > .builder-pricing-list{gap:0;border-inline-start:2px solid currentColor;padding-inline-start:1.25rem}
.builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-card{border:0;border-block-end:1px solid currentColor;padding:1.5rem 0}
.builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-card:first-child{padding-block-start:0}
.builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-badge{padding:.4rem .6rem;border:1px solid currentColor}
@container(min-width:60em){
 .builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-card{grid-template-columns:minmax(0,.75fr) minmax(0,2fr) minmax(0,1fr);column-gap:2rem}
 .builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-badge{grid-column:1;grid-row:1/4}
 .builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-card h3{grid-column:2;grid-row:1}
 .builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-card > .content-copy{grid-column:2;grid-row:2}
 .builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-features{grid-column:2;grid-row:3}
 .builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-value{grid-column:3;grid-row:1}
 .builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-unit{grid-column:3;grid-row:2}
 .builder-pricing[data-layout="section-pricing-home-work-record"] .builder-price-action{grid-column:3;grid-row:3;align-self:start}
}

/* Complete briefs follow natural reading columns, with their own content heights. */
.builder-pricing[data-layout="section-pricing-software-commission-folio"] > .shell > .builder-pricing-list{display:block}
.builder-pricing[data-layout="section-pricing-software-commission-folio"] .builder-price-card{break-inside:avoid;display:block;border:0;border-block-start:1px solid currentColor;padding:1.5rem 0;margin-block-end:1.75rem}
.builder-pricing[data-layout="section-pricing-software-commission-folio"] .builder-price-card > *{margin-block-end:1rem}
.builder-pricing[data-layout="section-pricing-software-commission-folio"] .builder-price-card h3{font-size:clamp(1.65rem,3vw,2.2rem)}
.builder-pricing[data-layout="section-pricing-software-commission-folio"] .builder-price-value{font-size:1.1rem;display:inline}
.builder-pricing[data-layout="section-pricing-software-commission-folio"] .builder-price-unit{display:block;margin-block-start:.35rem}
.builder-pricing[data-layout="section-pricing-software-commission-folio"] .builder-price-card .content-copy{font-size:1.05rem}
@container(min-width:56em){
 .builder-pricing[data-layout="section-pricing-software-commission-folio"] > .shell > .builder-pricing-list{columns:2;column-gap:clamp(2rem,5vw,4rem);column-rule:1px solid currentColor}
 .builder-pricing[data-layout="section-pricing-software-commission-folio"] .builder-price-card:first-child{border-block-start:0;padding-block-start:0}
}

CSS;
    }
}
