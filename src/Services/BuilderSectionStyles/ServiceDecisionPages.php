<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

final class ServiceDecisionPages
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"],[data-layout="section-faq-order-topic-folio"],[data-layout="section-form-service-case-folio"],[data-layout="section-gallery-whole-image-reader"]) > .shell { container-type:inline-size; container-name:sdp-reading; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .builder-pricing-list { display:grid; grid-template-columns:minmax(0,1fr); gap:2rem; margin:2rem 0 0; padding:0; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .builder-price-card { display:flow-root; min-width:0; width:auto; max-width:100%; margin:0; padding:1.5rem 0; border:0; border-block:1px solid currentColor; border-radius:0; overflow-wrap:anywhere; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .builder-price-card > * { min-width:0; max-width:100%; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .builder-price-card h3 { font-size:1.5em; line-height:1.4; margin:0 0 1rem; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .builder-price-badge { border:0; padding:0; margin:0 0 .75rem; font-size:.95em; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .builder-price-value { font-size:1.25em; line-height:1.5; margin:0 0 .5rem; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .builder-price-unit { line-height:1.6; margin:0 0 1.25rem; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .content-copy { line-height:1.8; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .builder-price-features { clear:both; padding:1.25rem 0 0 1.25rem; margin:1.25rem 0; border-block-start:1px solid currentColor; line-height:1.7; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .builder-price-action { min-height:44px; width:fit-content; max-width:100%; margin:1rem 0 0; white-space:normal; font:inherit; font-weight:700; }
.builder-pricing:is([data-layout="section-pricing-scope-action-reader"],[data-layout="section-pricing-commercial-sidenote"]) .builder-price-card--featured { border-block-start-width:3px; }

.builder-faq[data-layout="section-faq-order-topic-folio"] .builder-faq-entries { display:block; margin:1.75rem 0 0; padding:0; }
.builder-faq[data-layout="section-faq-order-topic-folio"] .builder-faq-entries > details { display:flow-root; break-inside:avoid; width:auto; max-width:100%; margin:0 0 1.5rem; padding:0; border:0; border-block-end:1px solid currentColor; border-radius:0; overflow:visible; }
.builder-faq[data-layout="section-faq-order-topic-folio"] summary { min-height:44px; padding:1rem .25rem; line-height:1.6; list-style-position:inside; overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-order-topic-folio"] .content-copy { max-width:none; margin:0; padding:.5rem .25rem 1.25rem; line-height:1.8; overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-order-topic-folio"] summary:focus-visible { outline:3px solid var(--builder-ink,currentColor); outline-offset:4px; }

[data-builder-block][data-layout="section-form-service-case-folio"] .contact-shell { display:grid; grid-template-columns:minmax(0,1fr); gap:1.5rem; min-width:0; max-width:none; margin:0; }
[data-builder-block][data-layout="section-form-service-case-folio"] .contact-shell > div:first-child { min-width:0; max-width:72ch; padding:0; }
[data-builder-block][data-layout="section-form-service-case-folio"] .contact-shell > div:first-child > .content-copy { line-height:1.7; overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-service-case-folio"] .contact-form { display:grid; grid-template-columns:minmax(0,1fr); gap:1.25rem; min-width:0; max-width:100%; margin:0; padding:0; background:transparent; box-shadow:none; }
[data-builder-block][data-layout="section-form-service-case-folio"] .contact-form label { display:grid; align-content:start; gap:.5rem; min-width:0; width:auto; max-width:100%; margin:0; padding:0; font-size:1em; color:var(--builder-ink); }
[data-builder-block][data-layout="section-form-service-case-folio"] .contact-form label :is(input,textarea) { min-width:0; width:100%; max-width:100%; min-height:44px; box-sizing:border-box; font:inherit; color:var(--muted); }
[data-builder-block][data-layout="section-form-service-case-folio"] .contact-form label textarea { min-height:12em; resize:vertical; }
[data-builder-block][data-layout="section-form-service-case-folio"] .contact-form > .small-note { margin:0; min-width:0; max-width:100%; padding:0; line-height:1.7; font-size:1em; color:var(--builder-ink); overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-service-case-folio"] .contact-form > button { width:fit-content; min-height:44px; max-width:100%; margin:0; font:inherit; font-weight:700; white-space:normal; overflow-wrap:anywhere; }

[data-builder-block][data-layout="section-gallery-whole-image-reader"] .gallery-grid { display:grid; grid-template-columns:minmax(0,1fr); gap:1.5rem; padding:0; margin:2rem 0 0; min-width:0; }
[data-builder-block][data-layout="section-gallery-whole-image-reader"] .gallery-card { min-width:0; width:auto; max-width:100%; padding:0; margin:0; }
[data-builder-block][data-layout="section-gallery-whole-image-reader"] .gallery-card img { display:block; width:100%; max-width:100%; height:auto; aspect-ratio:auto; object-fit:contain; border-radius:0; }

@container sdp-reading (min-width:56em) {
    .builder-pricing[data-layout="section-pricing-commercial-sidenote"] .builder-price-value,
    .builder-pricing[data-layout="section-pricing-commercial-sidenote"] .builder-price-unit { float:right; clear:right; width:30%; margin:0 0 .75rem 1.5rem; padding-inline-start:1rem; border-inline-start:2px solid currentColor; }
    .builder-faq[data-layout="section-faq-order-topic-folio"] .builder-faq-entries { columns:2; column-gap:2.5rem; column-rule:1px solid currentColor; }
    [data-builder-block][data-layout="section-form-service-case-folio"] .contact-shell { grid-template-columns:minmax(0,2fr) minmax(0,1fr); gap:1.25rem 2.5rem; --sdp-message-row:4; }
    [data-builder-block][data-layout="section-form-service-case-folio"] .contact-shell:not(:has(input[name="phone"])) { --sdp-message-row:3; }
    [data-builder-block][data-layout="section-form-service-case-folio"] .contact-shell > div:first-child { grid-column:1; grid-row:1 / var(--sdp-message-row); }
    [data-builder-block][data-layout="section-form-service-case-folio"] .contact-form { display:contents; }
    [data-builder-block][data-layout="section-form-service-case-folio"] .contact-shell:has(.contact-choice) { grid-template-columns:minmax(0,1fr) minmax(0,2fr); }
    [data-builder-block][data-layout="section-form-service-case-folio"] label:has(input[name="name"]) { grid-column:2; grid-row:1; }
    [data-builder-block][data-layout="section-form-service-case-folio"] label:has(input[name="email"]) { grid-column:2; grid-row:2; }
    [data-builder-block][data-layout="section-form-service-case-folio"] label:has(input[name="phone"]) { grid-column:2; grid-row:3; }
    [data-builder-block][data-layout="section-form-service-case-folio"] label:has(textarea[name="message"]) { grid-column:1; grid-row:var(--sdp-message-row) / calc(var(--sdp-message-row) + 2); }
    [data-builder-block][data-layout="section-form-service-case-folio"] .contact-form > .small-note { grid-column:2; grid-row:var(--sdp-message-row); }
    [data-builder-block][data-layout="section-form-service-case-folio"] .contact-form > button { grid-column:2; grid-row:calc(var(--sdp-message-row) + 1); align-self:end; }
}
@media (prefers-reduced-motion:no-preference) {
@container sdp-reading (min-width:56em) {
    .builder-pricing[data-layout="section-pricing-scope-action-reader"] .builder-price-card:has(> .builder-price-action) { display:grid; grid-template-columns:minmax(0,3fr) minmax(0,1fr); gap:.75rem 2rem; }
    .builder-pricing[data-layout="section-pricing-scope-action-reader"] .builder-price-card > * { grid-column:1; }
    .builder-pricing[data-layout="section-pricing-scope-action-reader"] .builder-price-badge { grid-row:1; }
    .builder-pricing[data-layout="section-pricing-scope-action-reader"] .builder-price-card h3 { grid-row:2; }
    .builder-pricing[data-layout="section-pricing-scope-action-reader"] .builder-price-value { grid-row:3; }
    .builder-pricing[data-layout="section-pricing-scope-action-reader"] .builder-price-unit { grid-row:4; }
    .builder-pricing[data-layout="section-pricing-scope-action-reader"] .builder-price-card > .content-copy { grid-row:5; }
    .builder-pricing[data-layout="section-pricing-scope-action-reader"] .builder-price-features { grid-row:6; }
    .builder-pricing[data-layout="section-pricing-scope-action-reader"] .builder-price-action { grid-column:2; grid-row:1 / 7; position:sticky; inset-block-start:1rem; align-self:start; margin:0; }
    [data-builder-block][data-layout="section-gallery-whole-image-reader"] .gallery-grid { display:block; height:min(40rem,calc(100vh - 8rem)); height:min(40rem,calc(100svh - 8rem)); overflow-y:auto; overflow-x:hidden; scroll-snap-type:y mandatory; border:1px solid currentColor; }
    [data-builder-block][data-layout="section-gallery-whole-image-reader"] .gallery-card { box-sizing:border-box; height:100%; min-height:100%; padding:.5rem; scroll-snap-align:start; }
    [data-builder-block][data-layout="section-gallery-whole-image-reader"] .gallery-card img { width:100%; height:100%; object-fit:contain; }
}
}
CSS;
    }

    public static function comparison(): string
    {
        return <<<'CSS'
/* Full photographs with a title rail and a pottery-wheel motif. */
[data-layout="section-gallery-whole-image-reader"]:has([data-compare-photos]) h2 {
    font-size:clamp(2.25rem,6cqw,5.5rem); line-height:1.02; letter-spacing:-.055em;
    text-wrap:balance; margin:0; overflow-wrap:anywhere;
}
[data-layout="section-gallery-whole-image-reader"] .gallery-grid[data-compare-photos] {
    display:flex; flex-flow:column nowrap; height:auto; gap:2rem; border:none;
    overflow:visible; margin:1.5rem 0 0; counter-reset:plate;
}
[data-layout="section-gallery-whole-image-reader"] .gallery-grid[data-compare-photos] > .gallery-card {
    flex:none; width:100%;
    counter-increment:plate; padding:0; height:auto; min-height:0;
}
[data-layout="section-gallery-whole-image-reader"] [data-compare-photos] > .gallery-card img {
    height:auto; aspect-ratio:3 / 2; max-height:68svh;
}
[data-layout="section-gallery-whole-image-reader"] [data-compare-photos] .gallery-card > .gallery-caption {
    margin:.85em 0 0; padding:.8em 0 .4em; border-top:1px solid currentColor; font-size:1rem;
}
[data-layout="section-gallery-whole-image-reader"] [data-compare-photos] .gallery-caption::before {
    content:counter(plate,decimal-leading-zero); margin-inline-end:1rem;
    font:600 .82em/1 ui-monospace,monospace; font-variant-numeric:tabular-nums;
}
[data-layout="section-gallery-whole-image-reader"]:has([data-compare-photos]) { container:ceramics / inline-size; }
@container ceramics (min-width:55rem) {
    [data-layout="section-gallery-whole-image-reader"] > .shell:has([data-compare-photos]) {
        display:grid; grid-template-columns:minmax(0,3fr) minmax(0,7fr); gap:1.75rem clamp(1.5rem,4cqw,4rem);
        grid-template-rows:auto 1fr; align-items:start;
    }
    [data-layout="section-gallery-whole-image-reader"]:has([data-compare-photos]) h2::before {
        content:""; display:block; width:clamp(5rem,10cqw,9rem); aspect-ratio:1; border-radius:50%;
        background:repeating-radial-gradient(circle at center,currentColor 0 1px,transparent 1.5px 8%);
        margin-bottom:clamp(1.5rem,4cqw,4rem);
    }
    [data-layout="section-gallery-whole-image-reader"] .gallery-grid[data-compare-photos] {
        grid-column:2; grid-row:1 / span 2; margin:0;
    }
    main [data-builder-block][data-layout="section-gallery-whole-image-reader"] button.sc-compare-open {
        grid-column:1; grid-row:2; margin:0;
    }
    @media screen and (min-height:40rem) and (prefers-reduced-motion:no-preference) {
        [data-layout="section-gallery-whole-image-reader"] .gallery-grid[data-compare-photos] {
            overflow-y:auto; max-height:min(76svh,43rem); scroll-snap-type:y proximity; padding-inline-end:.5em;
        }
    }
}
CSS;
    }
}
