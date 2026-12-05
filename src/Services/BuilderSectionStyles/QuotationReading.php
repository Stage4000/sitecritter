<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Whole quotation/source units in native editorial reading columns. */
final class QuotationReading
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-testimonials[data-layout="section-testimonials-annotated-columns"] > .shell { container-type:inline-size; container-name:quotation-reading; }
.builder-testimonials[data-layout="section-testimonials-annotated-columns"] > .shell > h2 { max-width:24ch; margin-block-end:1.75rem; padding-block-end:1.25rem; border-block-end:.2rem solid currentColor; }
.builder-testimonials[data-layout="section-testimonials-annotated-columns"] .builder-structured-list { display:block; margin:0; padding:0; min-width:0; column-count:1; column-gap:3rem; column-rule:1px solid currentColor; }
.builder-testimonials[data-layout="section-testimonials-annotated-columns"] .builder-structured-list > .builder-entry { display:block; width:auto; max-width:100%; min-width:0; margin:0 0 2.25rem; padding:0; border:0; border-radius:0; break-inside:avoid; overflow-wrap:anywhere; }
.builder-testimonials[data-layout="section-testimonials-annotated-columns"] blockquote { margin:0 0 1.25rem; padding:0; }
.builder-testimonials[data-layout="section-testimonials-annotated-columns"] blockquote p { margin:0; font-size:clamp(1.35rem,2.8vw,2rem); line-height:1.5; }
.builder-testimonials[data-layout="section-testimonials-annotated-columns"] figcaption { display:grid; gap:.35rem; margin-inline-start:1.25rem; padding-inline-start:1rem; border-inline-start:.18rem solid currentColor; line-height:1.65; min-width:0; }
.builder-testimonials[data-layout="section-testimonials-annotated-columns"] .builder-entry-image { float:inline-start; width:3rem; height:3rem; max-width:100%; margin:0 1rem .5rem 0; object-fit:cover; border-radius:50%; }
@container quotation-reading (min-width:42em) {
    .builder-testimonials[data-layout="section-testimonials-annotated-columns"] .builder-structured-list { column-count:2; }
}
CSS;
    }
}
