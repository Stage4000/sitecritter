<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Existing offer and quotation fields retain their native editing and source order. */
final class OffersAndVoicesExpansion
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-pricing[data-layout="section-pricing-inclusion-docket"] > .shell{ container-type:inline-size; container-name:ov-offers; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-pricing-list{ display:grid; grid-template-columns:minmax(0,1fr); gap:2.5rem; padding:0; margin:2rem 0 0; min-width:0; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-card{ display:block; width:auto; max-width:100%; min-width:0; margin:0; padding:1.5rem 0; border:0; border-block-start:1px solid currentColor; border-radius:0; overflow-wrap:anywhere; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-card > *{ min-width:0; max-width:100%; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-card h3{ font-size:1.5em; line-height:1.35; margin:0 0 1rem; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-value{ font-size:1.2em; line-height:1.5; margin:0 0 .4rem; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-unit{ line-height:1.5; margin:0 0 1.25rem; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-badge{ border:0; border-radius:0; padding:0; margin:0 0 .75rem; font-size:.9em; font-weight:700; line-height:1.5; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .content-copy{ line-height:1.7; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-features{ padding:0; margin:1.25rem 0; list-style:none; line-height:1.7; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-features li { margin:0; padding:1rem 0; border-block-end:1px solid currentColor; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-action{ width:fit-content; max-width:100%; margin:1rem 0 0; white-space:normal; }
.builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-card--featured{ border-block-start-width:3px; }

@container ov-offers (min-width:44em) {
    .builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-card { display:grid; grid-template-columns:minmax(0,3fr) minmax(0,7fr); grid-template-rows:repeat(5,auto) 1fr; gap:.75rem 2rem; align-content:start; }
    .builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-badge { grid-column:1; grid-row:1; margin:0; }
    .builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-card h3 { grid-column:1; grid-row:2; margin:0; }
    .builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-value { grid-column:1; grid-row:3; margin:0; }
    .builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-unit { grid-column:1; grid-row:4; margin:0; }
    .builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-card > .content-copy { grid-column:1; grid-row:5; }
    .builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-features { grid-column:2; grid-row:1 / 7; border-inline-start:1px solid currentColor; margin:0; padding-inline-start:2rem; }
    .builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-features li:first-child { padding-block-start:0; }
    .builder-pricing[data-layout="section-pricing-inclusion-docket"] .builder-price-action { grid-column:1; grid-row:6; align-self:start; }
}


.builder-testimonials[data-layout="section-testimonials-commonplace-flow"] > .shell { container-type:inline-size; container-name:ov-voices; }
.builder-testimonials[data-layout="section-testimonials-commonplace-flow"] .builder-structured-list { display:block; min-width:0; margin:2rem 0 0; padding:0; line-height:2.3; }
.builder-testimonials[data-layout="section-testimonials-commonplace-flow"] .builder-entry { display:block; width:auto; max-width:100%; margin:0 0 1.5rem; padding:0; border:0; border-radius:0; overflow:visible; overflow-wrap:anywhere; }
.builder-testimonials[data-layout="section-testimonials-commonplace-flow"] blockquote,
.builder-testimonials[data-layout="section-testimonials-commonplace-flow"] blockquote p { display:inline; margin:0; padding:0; font-size:1.45em; line-height:1.65; }
.builder-testimonials[data-layout="section-testimonials-commonplace-flow"] blockquote { font-size:1em; }
.builder-testimonials[data-layout="section-testimonials-commonplace-flow"] figcaption { display:block; margin:.5rem 0 0; font-size:1em; line-height:1.7; }
.builder-testimonials[data-layout="section-testimonials-commonplace-flow"] figcaption strong { display:inline; margin-inline-end:.4em; }
.builder-testimonials[data-layout="section-testimonials-commonplace-flow"] figcaption span { display:inline; margin:0; font-size:1em; padding-inline-start:.5em; border-inline-start:1px solid currentColor; }
.builder-testimonials[data-layout="section-testimonials-commonplace-flow"] .builder-entry-image { display:inline-block; vertical-align:middle; width:2.75em; height:2.75em; max-width:100%; margin:0 .5em 0 0; object-fit:cover; border-radius:50%; }
@container ov-voices (min-width:44em) {
    .builder-testimonials[data-layout="section-testimonials-commonplace-flow"] .builder-entry { display:inline; margin:0; }
    .builder-testimonials[data-layout="section-testimonials-commonplace-flow"] figcaption { display:inline; margin:0 0 0 .5em; }
    .builder-testimonials[data-layout="section-testimonials-commonplace-flow"] .builder-entry + .builder-entry::before { content:""; display:inline-block; vertical-align:middle; width:2em; border-block-start:1px solid currentColor; margin-inline:1em; }
}
CSS;
    }
}
