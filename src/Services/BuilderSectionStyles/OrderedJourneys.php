<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Authored reading relationships for the existing ordered process markup. */
final class OrderedJourneys
{
    public static function css(): string
    {
        return <<<'CSS'
/* Keep the actual ordered list, counter and editable step fields. */
.builder-process[data-layout="section-process-enquiry-register"] .builder-structured-list.row,
.builder-process[data-layout="section-process-print-approval-gate"] .builder-structured-list.row,
.builder-process[data-layout="section-process-brief-exchange"] .builder-structured-list.row,
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-structured-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:0;list-style:none;padding:0;margin:1.75rem 0 0;min-width:0}
.builder-process[data-layout="section-process-enquiry-register"] .builder-entry,
.builder-process[data-layout="section-process-print-approval-gate"] .builder-entry,
.builder-process[data-layout="section-process-brief-exchange"] .builder-entry,
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry{display:grid;grid-template-columns:2.25rem minmax(0,1fr);gap:.875rem;align-items:start;width:100%;max-width:100%;min-width:0;margin:0;padding:0;border:0;border-radius:0;overflow:visible;background:transparent}
.builder-process[data-layout="section-process-enquiry-register"] .builder-entry::before,
.builder-process[data-layout="section-process-print-approval-gate"] .builder-entry::before,
.builder-process[data-layout="section-process-brief-exchange"] .builder-entry::before,
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry::before{min-width:0;margin:0;font-size:1.1rem;font-weight:700;line-height:1.5;font-variant-numeric:tabular-nums;color:inherit}
.builder-process[data-layout="section-process-enquiry-register"] .builder-entry-copy,
.builder-process[data-layout="section-process-print-approval-gate"] .builder-entry-copy,
.builder-process[data-layout="section-process-brief-exchange"] .builder-entry-copy,
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry-copy{min-width:0;padding:0}
.builder-process[data-layout="section-process-enquiry-register"] .builder-entry h3,
.builder-process[data-layout="section-process-print-approval-gate"] .builder-entry h3,
.builder-process[data-layout="section-process-brief-exchange"] .builder-entry h3,
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry h3{margin:0 0 .65rem;font-size:1.2rem;line-height:1.35;overflow-wrap:anywhere}
.builder-process[data-layout="section-process-enquiry-register"] .builder-entry .content-copy,
.builder-process[data-layout="section-process-print-approval-gate"] .builder-entry .content-copy,
.builder-process[data-layout="section-process-brief-exchange"] .builder-entry .content-copy,
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry .content-copy{max-width:none;line-height:1.75;overflow-wrap:anywhere}

/* A register aligns the action and its supporting information in separate lanes. */
.builder-process[data-layout="section-process-enquiry-register"] .builder-structured-list.row{border-block-start:2px solid currentColor}
.builder-process[data-layout="section-process-enquiry-register"] .builder-entry{row-gap:.5rem;padding-block:1.5rem;border-block-end:1px solid currentColor}
.builder-process[data-layout="section-process-enquiry-register"] .builder-entry-copy{display:contents}
.builder-process[data-layout="section-process-enquiry-register"] .builder-entry::before{grid-column:1;grid-row:1/span 2}
.builder-process[data-layout="section-process-enquiry-register"] .builder-entry h3{grid-column:2;grid-row:1;margin:0}
.builder-process[data-layout="section-process-enquiry-register"] .builder-entry .content-copy{grid-column:2;grid-row:2}
@media (min-width:768px){
 .builder-process[data-layout="section-process-enquiry-register"] .builder-entry{grid-template-columns:3rem minmax(0,1fr) minmax(0,2fr);column-gap:clamp(1.25rem,3vw,2.5rem)}
 .builder-process[data-layout="section-process-enquiry-register"] .builder-entry::before{grid-row:1}
 .builder-process[data-layout="section-process-enquiry-register"] .builder-entry .content-copy{grid-column:3;grid-row:1}
}

/* An actual approval checkpoint separates preparation from fulfilment. */
.builder-process[data-layout="section-process-print-approval-gate"] .builder-structured-list.row{gap:1.5rem}
.builder-process[data-layout="section-process-print-approval-gate"] .builder-entry{padding-block-start:1.25rem;border-block-start:1px solid currentColor}
.builder-process[data-layout="section-process-print-approval-gate"] .builder-entry:nth-child(3){padding:clamp(1rem,3vw,2rem);border:2px solid currentColor;border-inline-start-width:.5rem;grid-template-columns:2.75rem minmax(0,1fr)}
.builder-process[data-layout="section-process-print-approval-gate"] .builder-entry:nth-child(3)::before{font-size:2rem;line-height:1.2}
.builder-process[data-layout="section-process-print-approval-gate"] .builder-entry:nth-child(3) h3{font-size:clamp(1.35rem,2.5vw,1.8rem)}
.builder-process[data-layout="section-process-print-approval-gate"] .builder-entry:nth-child(3) .content-copy{max-width:70ch}
@media (min-width:768px){
 .builder-process[data-layout="section-process-print-approval-gate"] .builder-structured-list.row{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:2rem;row-gap:2rem}
 .builder-process[data-layout="section-process-print-approval-gate"] .builder-entry:nth-child(3){grid-column:1/-1}
}

/* A contribution and response share one joined exchange, not two floating cards. */
.builder-process[data-layout="section-process-brief-exchange"] .builder-entry{padding:clamp(1rem,2.5vw,1.5rem);border-inline:1px solid currentColor}
.builder-process[data-layout="section-process-brief-exchange"] .builder-entry:nth-child(odd){border-block-start:1px solid currentColor}
.builder-process[data-layout="section-process-brief-exchange"] .builder-entry:nth-child(even){border-block-start:1px dashed currentColor;border-block-end:1px solid currentColor;margin-block-end:1.5rem}
.builder-process[data-layout="section-process-brief-exchange"] .builder-entry:last-child:nth-child(odd){border-block-end:1px solid currentColor}
.builder-process[data-layout="section-process-brief-exchange"] .builder-entry:nth-child(even) .builder-entry-copy{padding-inline-start:.75rem;border-inline-start:3px solid currentColor}
@media (max-width:30rem){
 .builder-process[data-layout="section-process-print-approval-gate"] .builder-entry:nth-child(3),
 .builder-process[data-layout="section-process-brief-exchange"] .builder-entry{grid-template-columns:minmax(0,1fr);gap:.65rem}
}
@media (min-width:768px){
 .builder-process[data-layout="section-process-brief-exchange"] .builder-structured-list.row{grid-template-columns:repeat(2,minmax(0,1fr));row-gap:1.5rem}
 .builder-process[data-layout="section-process-brief-exchange"] .builder-entry:nth-child(odd){border-block-end:1px solid currentColor;border-inline-end:0}
 .builder-process[data-layout="section-process-brief-exchange"] .builder-entry:nth-child(even){border-block-start:1px solid currentColor;border-inline-start:1px dashed currentColor;margin-block-end:0}
}

/* Preparation reads down the first folio column, then the visit continues in the next. */
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-structured-list.row{gap:1.5rem;container:process-folio / inline-size}
@container process-folio (max-width:14rem){
 .builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry{grid-template-columns:minmax(0,1fr);row-gap:.5rem}
 .builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry::before{justify-self:start}
}
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry{padding-block-start:1.25rem;border-block-start:1px solid currentColor}
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry::before{padding-block-end:.25rem;border-block-end:2px solid currentColor}
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry:is(:first-child,:nth-child(4)){border-block-start-width:3px}
.builder-process[data-layout="section-process-museum-visit-folio"] .builder-entry:is(:first-child,:nth-child(4)) h3{font-size:1.35rem}
@media (min-width:768px){
 .builder-process[data-layout="section-process-museum-visit-folio"] .builder-structured-list.row:has(> :nth-child(6)){grid-template-columns:repeat(2,minmax(0,1fr));grid-template-rows:repeat(3,auto);grid-auto-flow:column;column-gap:clamp(1.5rem,4vw,3.5rem);row-gap:1.5rem}
 .builder-process[data-layout="section-process-museum-visit-folio"] .builder-structured-list.row:has(> :nth-child(6)) > .builder-entry:nth-child(-n+3){padding-inline-end:clamp(1rem,2.5vw,2rem);border-inline-end:1px solid currentColor}
}
CSS;
    }
}
