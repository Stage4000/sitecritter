<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Editable invitation cover, garden identity folios and deliverable-first dossiers. */
final class OfferActionReadings
{
    public static function css(): string
    {
        return <<<'CSS'
/* Shared foundations retain native typed content and the Bootstrap renderer grid. */
[data-builder-block]:is([data-layout="section-cta-invitation-anchor"],[data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]){container-type:inline-size;container-name:offer-action}
[data-builder-block]:is([data-layout="section-cta-invitation-anchor"],[data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) > .shell{max-width:75rem;padding-inline:clamp(1rem,4vw,3rem);margin-inline:auto}
[data-builder-block]:is([data-layout="section-cta-invitation-anchor"],[data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) :is(h2,h3,.content-copy,a,li){overflow-wrap:anywhere;word-break:normal;min-width:0}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) > .shell > h2{max-width:19ch;margin:0 0 1.5rem;font-family:var(--sc-text-display-family,Georgia,serif);font-size:var(--sc-text-display-size,clamp(2.4rem,5.8vw,4.7rem));font-weight:500;line-height:1.06;letter-spacing:-.045em}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) > .shell > .content-copy{max-width:62ch;margin:0;font-size:var(--sc-text-body-size,1.1rem);line-height:1.75}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-pricing-list{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:2.75rem 0 0;padding:0}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-card{display:grid;grid-template-columns:minmax(0,1fr);gap:1rem;align-content:start;position:relative;width:100%;max-width:100%;min-width:0;margin:0;border-radius:0;box-shadow:none}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-card > *{max-width:100%;min-width:0;margin:0}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-value{font-family:var(--sc-text-subheading-family,system-ui,sans-serif);font-size:var(--sc-text-subheading-size,1.2rem);font-weight:650;line-height:1.4}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-unit{font-size:var(--sc-text-small-size,.95rem);line-height:1.6}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-card > .content-copy{font-size:var(--sc-text-body-size,1rem);line-height:1.75}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-badge{justify-self:start;align-self:start;max-width:100%;padding:0;border:0;border-radius:0;font-size:var(--sc-text-small-size,.85rem);font-weight:650;line-height:1.5;letter-spacing:.05em}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-features{max-width:100%;margin:0;padding:0;list-style:none;line-height:1.65}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-action{display:inline-flex;align-items:center;justify-content:center;justify-self:start;align-self:end;min-height:48px;width:auto;max-width:100%;margin:.75rem 0 0;padding:.8rem 1.15rem;border:1px solid currentColor;border-radius:0;font-size:1rem;font-weight:650;line-height:1.5;white-space:normal;text-align:center;background:var(--accent);color:var(--accent-text)}
.builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-action:focus-visible,.builder-cta[data-layout="section-cta-invitation-anchor"] .builder-cta-button:focus-visible{outline:3px solid var(--builder-ink,currentColor);outline-offset:5px}

/* The native enquiry link is a typographic book cover, with a drawn arrow. */
.builder-cta[data-layout="section-cta-invitation-anchor"] > .shell.row{display:grid;grid-template-columns:minmax(0,1fr);gap:1.75rem;align-items:start;justify-items:stretch;margin-block:0}
.builder-cta[data-layout="section-cta-invitation-anchor"] .builder-block-copy{display:contents}
.builder-cta[data-layout="section-cta-invitation-anchor"] > .shell.row > *{width:auto;max-width:100%;min-width:0;margin:0}
.builder-cta[data-layout="section-cta-invitation-anchor"] h2{position:relative;margin:0;padding:1.25rem 2rem 0 0;border-block-start:2px solid currentColor;font-family:var(--sc-text-heading-family,system-ui,sans-serif);font-size:var(--sc-text-heading-size,1.25rem);font-weight:650;line-height:1.4;letter-spacing:0}
.builder-cta[data-layout="section-cta-invitation-anchor"] h2::after{content:"";position:absolute;inset-inline-end:0;inset-block-start:1.5rem;width:.9rem;height:.9rem;background:var(--accent);border-radius:50%}
.builder-cta[data-layout="section-cta-invitation-anchor"] .content-copy{max-width:43ch;margin:0;font-size:var(--sc-text-body-size,1.05rem);line-height:1.85}
.builder-cta[data-layout="section-cta-invitation-anchor"] .builder-cta-button{display:flex;position:relative;align-items:flex-start;justify-content:flex-start;width:auto;min-height:17rem;max-width:100%;margin:0;padding:1.35rem 1.35rem 5.5rem;border:0;border-radius:0 2.75rem 0 0;background:var(--accent);color:var(--accent-text);font-family:var(--sc-text-display-family,system-ui,sans-serif);font-size:var(--sc-text-display-size,clamp(2.75rem,6.5vw,5.3rem));font-weight:600;line-height:1.04;letter-spacing:-.055em;white-space:normal;text-decoration:none;box-sizing:border-box}
.builder-cta[data-layout="section-cta-invitation-anchor"] .builder-cta-button::before{content:"";position:absolute;inset-inline-end:1.5rem;inset-block-end:3rem;width:3.5rem;height:.18rem;background:currentColor;transform:rotate(-45deg);transform-origin:right center}
.builder-cta[data-layout="section-cta-invitation-anchor"] .builder-cta-button::after{content:"";position:absolute;inset-inline-end:1.5rem;inset-block-end:1.5rem;width:1.5rem;height:1.5rem;border-block-start:.18rem solid currentColor;border-inline-end:.18rem solid currentColor}
.builder-cta[data-layout="section-cta-invitation-anchor"] .builder-cta-button:hover{text-decoration:underline;text-underline-offset:.1em;text-decoration-thickness:.04em}

/* Offer identity occupies its own washed margin; complete scope remains adjoining. */
.builder-pricing[data-layout="section-pricing-offer-title-address"]{--folio-wash:#f0f3e9;--folio-paper:#fff}
.builder-pricing[data-layout="section-pricing-offer-title-address"][data-tone="tint"]{--folio-wash:#e0eadf;--folio-paper:#edf5fa}
.builder-pricing[data-layout="section-pricing-offer-title-address"][data-tone="dark"]{--folio-wash:#203d3b;--folio-paper:#152a36}
.builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-card{padding:1.5rem;border:1px solid currentColor;background:var(--folio-wash)}
.builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-card h3{max-width:12ch;margin:0 0 .5rem;padding-block-end:1.5rem;border-block-end:.35rem solid var(--accent);font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(2.35rem,4.7vw,3.7rem));font-weight:500;line-height:1.05;letter-spacing:-.035em}
.builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-features li{position:relative;padding:.8rem 0 .8rem 1.25rem;border-block-start:1px solid currentColor;font-size:var(--sc-text-body-size,1rem)}
.builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-features li::before{content:"";position:absolute;inset-inline-start:0;inset-block-start:1.3rem;width:.45rem;height:.45rem;background:currentColor;border-radius:50%}

/* Two dark dossier covers give the first actual inclusion the primary role. */
.builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-card{--builder-ink:#f7f3e8;--muted:#dce8df;color:#f7f3e8;background:#193b34;border:0;border-block-start:.4rem solid var(--accent);border-radius:0 3.5rem 0 0;padding:1.5rem}
.builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-card h3{font-family:var(--sc-text-heading-family,system-ui,sans-serif);font-size:var(--sc-text-heading-size,1.3rem);font-weight:650;line-height:1.35;letter-spacing:-.02em}
.builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-badge{padding-block-end:1rem;border-block-end:1px solid currentColor;justify-self:stretch;padding-inline-end:1rem}
.builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-value{font-size:var(--sc-text-small-size,1rem);font-weight:500}
.builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-unit{margin-block-start:-.5rem}
.builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-features li{padding:1rem 0;border-block-start:1px solid currentColor;font-size:var(--sc-text-body-size,1rem)}
.builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-features li:first-child{padding:1.25rem 0 1.75rem;border:0;font-family:var(--sc-text-display-family,Georgia,serif);font-size:var(--sc-text-display-size,clamp(2rem,3.6vw,2.9rem));font-weight:400;line-height:1.12;letter-spacing:-.035em}
.builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-action{justify-self:stretch;background:#f7f3e8;color:#193b34;border-color:#f7f3e8}
@container offer-action (min-width:48em){
 .builder-cta[data-layout="section-cta-invitation-anchor"] > .shell.row{grid-template-columns:minmax(0,4fr) minmax(0,7fr);column-gap:3rem;row-gap:2rem}
 .builder-cta[data-layout="section-cta-invitation-anchor"] h2{grid-column:1/-1}
 .builder-cta[data-layout="section-cta-invitation-anchor"] .content-copy{grid-column:1;grid-row:2;padding-block-start:.5rem}
 .builder-cta[data-layout="section-cta-invitation-anchor"] .builder-cta-button{grid-column:2;grid-row:2;padding:2rem 2rem 6rem;min-height:22rem}
 .builder-pricing[data-layout="section-pricing-handover-premise"] .builder-pricing-list{grid-template-columns:repeat(2,minmax(0,1fr));align-items:stretch}
 .builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-card{padding:2rem;grid-template-rows:auto auto auto auto auto 1fr auto}
}
@container offer-action (min-width:60em){
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-card{grid-template-columns:minmax(0,4fr) minmax(0,7fr);gap:.7rem 3rem;padding:2rem;background:var(--folio-paper);isolation:isolate}
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-card::before{content:"";position:absolute;inset:0 63% 0 0;background:var(--folio-wash);z-index:-1}
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-badge{grid-column:1;grid-row:1;padding-inline-end:1rem}
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-card h3{grid-column:1;grid-row:2/7;align-self:start;margin:1rem 0 0;padding-inline-end:.75rem;padding-block-end:2rem}
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-card h3::after{content:"";display:block;width:3.75rem;height:3.75rem;margin-block-start:3rem;border:.55rem solid var(--accent);border-radius:50%;box-sizing:border-box}
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-value{grid-column:2;grid-row:1}
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-unit{grid-column:2;grid-row:2}
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-card > .content-copy{grid-column:2;grid-row:3;margin-block:.4rem}
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-features{grid-column:2;grid-row:4}
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-action{grid-column:2;grid-row:5}
}
/* Keep usable reading width when the visitor enlarges the root text size. */
@container offer-action (max-width:24em){
 [data-builder-block]:is([data-layout="section-cta-invitation-anchor"],[data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) > .shell{padding-inline:16px}
 .builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) > .shell > h2{font-size:var(--sc-text-display-size,clamp(2rem,12cqi,4.7rem))}
 .builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-card{padding:20px}
 .builder-pricing[data-layout="section-pricing-offer-title-address"] .builder-price-card h3{font-size:var(--sc-text-heading-size,clamp(1.5rem,11.5cqi,2.35rem))}
 .builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-card h3{font-size:var(--sc-text-heading-size,clamp(1.2rem,6.5cqi,1.3rem))}
 .builder-pricing[data-layout="section-pricing-handover-premise"] .builder-price-features li:first-child{font-size:var(--sc-text-display-size,clamp(1.65rem,10cqi,2.5rem))}
 .builder-pricing:is([data-layout="section-pricing-offer-title-address"],[data-layout="section-pricing-handover-premise"]) .builder-price-action{padding-inline:12px}
 .builder-cta[data-layout="section-cta-invitation-anchor"] .builder-cta-button{padding-inline:20px;font-size:var(--sc-text-display-size,clamp(2rem,13.75cqi,4rem))}
}
CSS;
    }
}
