<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

final class TransactionJourneys
{
 public static function css(): string
 {
  return <<<'CSS'
.builder-cards[data-layout="section-cards-travel-enquiry-passes"] { container-type:inline-size;container-name:transaction-reading; }
.builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry { position:relative;display:block;min-width:0;max-width:100%;width:auto;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry-copy { padding:0;min-width:0; }
.builder-cards[data-layout="section-cards-travel-enquiry-passes"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry-image { display:block;width:100%;height:auto;object-fit:contain;margin:0 0 1rem; }
.builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry-action { min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-account-routing-column"] { container-type:inline-size;container-name:transaction-reading; }
.builder-cards[data-layout="section-cards-account-routing-column"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-cards[data-layout="section-cards-account-routing-column"] .builder-entry { position:relative;display:block;min-width:0;max-width:100%;width:auto;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-cards[data-layout="section-cards-account-routing-column"] .builder-entry-copy { padding:0;min-width:0; }
.builder-cards[data-layout="section-cards-account-routing-column"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-account-routing-column"] .builder-entry-image { display:block;width:100%;height:auto;object-fit:contain;margin:0 0 1rem; }
.builder-cards[data-layout="section-cards-account-routing-column"] .builder-entry-action { min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-repair-reference-panels"] { container-type:inline-size;container-name:transaction-reading; }
.builder-cards[data-layout="section-cards-repair-reference-panels"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-cards[data-layout="section-cards-repair-reference-panels"] .builder-entry { position:relative;display:block;min-width:0;max-width:100%;width:auto;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-cards[data-layout="section-cards-repair-reference-panels"] .builder-entry-copy { padding:0;min-width:0; }
.builder-cards[data-layout="section-cards-repair-reference-panels"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-repair-reference-panels"] .builder-entry-image { display:block;width:100%;height:auto;object-fit:contain;margin:0 0 1rem; }
.builder-cards[data-layout="section-cards-repair-reference-panels"] .builder-entry-action { min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-itinerary-axis"] { container-type:inline-size;container-name:transaction-reading; }
.builder-process[data-layout="section-process-itinerary-axis"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-process[data-layout="section-process-itinerary-axis"] .builder-entry { position:relative;display:block;min-width:0;max-width:100%;width:auto;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-process[data-layout="section-process-itinerary-axis"] .builder-entry-copy { padding:0;min-width:0; }
.builder-process[data-layout="section-process-itinerary-axis"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-itinerary-axis"] .builder-entry::before { display:block;margin:0 0 .75rem; }
.builder-process[data-layout="section-process-repair-return-loop"] { container-type:inline-size;container-name:transaction-reading; }
.builder-process[data-layout="section-process-repair-return-loop"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-process[data-layout="section-process-repair-return-loop"] .builder-entry { position:relative;display:block;min-width:0;max-width:100%;width:auto;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-process[data-layout="section-process-repair-return-loop"] .builder-entry-copy { padding:0;min-width:0; }
.builder-process[data-layout="section-process-repair-return-loop"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-repair-return-loop"] .builder-entry::before { display:block;margin:0 0 .75rem; }
.builder-process[data-layout="section-process-case-reading-register"] { container-type:inline-size;container-name:transaction-reading; }
.builder-process[data-layout="section-process-case-reading-register"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-process[data-layout="section-process-case-reading-register"] .builder-entry { position:relative;display:block;min-width:0;max-width:100%;width:auto;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-process[data-layout="section-process-case-reading-register"] .builder-entry-copy { padding:0;min-width:0; }
.builder-process[data-layout="section-process-case-reading-register"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-case-reading-register"] .builder-entry::before { display:block;margin:0 0 .75rem; }
.builder-process[data-layout="section-process-consignment-running-margin"] { container-type:inline-size;container-name:transaction-reading; }
.builder-process[data-layout="section-process-consignment-running-margin"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-process[data-layout="section-process-consignment-running-margin"] .builder-entry { position:relative;display:block;min-width:0;max-width:100%;width:auto;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-process[data-layout="section-process-consignment-running-margin"] .builder-entry-copy { padding:0;min-width:0; }
.builder-process[data-layout="section-process-consignment-running-margin"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-consignment-running-margin"] .builder-entry::before { display:block;margin:0 0 .75rem; }

.builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry { display:grid; }
.builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry-copy { display:contents; }
.builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry-action { margin:1.25rem 0 0;justify-self:start; }
.builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry-image { width:min(100%,24rem);max-height:14rem;justify-self:start; }
.builder-cards[data-layout="section-cards-account-routing-column"] .builder-entry { border:0;border-block-start:1px solid currentColor; }
.builder-process[data-layout="section-process-itinerary-axis"] .builder-entry,
.builder-process[data-layout="section-process-consignment-running-margin"] .builder-entry { border:0;border-block-start:1px solid currentColor; }
.builder-process[data-layout="section-process-case-reading-register"] .builder-entry { display:grid;grid-template-columns:2.5rem minmax(0,1fr);gap:1rem;border:0;border-block-start:1px solid currentColor;padding-inline:0; }
.builder-process[data-layout="section-process-case-reading-register"] .builder-entry h3 { display:inline;font-size:1em;line-height:1.8;margin:0 .4em 0 0; }
.builder-process[data-layout="section-process-case-reading-register"] .builder-entry .content-copy { display:inline;line-height:1.8; }
@container transaction-reading (min-width:56em) {
 .builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry { grid-template-columns:minmax(0,3fr) minmax(10rem,1fr);gap:0 2rem; }
 .builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry-image,
 .builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry h3,
 .builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry .content-copy { grid-column:1; }
 .builder-cards[data-layout="section-cards-travel-enquiry-passes"] .builder-entry-action { grid-column:2;grid-row:1/5;margin:0;align-self:stretch;justify-self:stretch;justify-content:center;text-align:center;border-inline-start:2px dashed currentColor;padding:1.5rem; }
 .builder-cards[data-layout="section-cards-account-routing-column"] > .shell { display:grid;grid-template-columns:minmax(0,2fr) minmax(0,3fr);gap:3rem; }
 .builder-cards[data-layout="section-cards-account-routing-column"] > .shell > h2 { align-self:start;position:static; }
 .builder-cards[data-layout="section-cards-account-routing-column"] .builder-structured-list { margin:0; }
 .builder-cards[data-layout="section-cards-repair-reference-panels"] .builder-entry:has(>.builder-entry-image) { display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:2rem; }
 .builder-cards[data-layout="section-cards-repair-reference-panels"] .builder-entry-image { grid-column:2;grid-row:1;margin:0;height:100%;min-height:0;object-fit:contain; }
 .builder-cards[data-layout="section-cards-repair-reference-panels"] .builder-entry-copy { grid-column:1;grid-row:1;align-self:center; }
 .builder-process[data-layout="section-process-itinerary-axis"] .builder-entry { display:grid;grid-template-columns:minmax(0,2fr) 3rem minmax(0,3fr);gap:1.5rem;padding-inline:0; }
 .builder-process[data-layout="section-process-itinerary-axis"] .builder-entry-copy { display:contents; }
 .builder-process[data-layout="section-process-itinerary-axis"] .builder-entry::before { grid-column:2;grid-row:1;margin:0;text-align:center;border-inline:1px solid currentColor;padding-block:1rem; }
 .builder-process[data-layout="section-process-itinerary-axis"] h3 { grid-column:1;grid-row:1;align-self:center; }
 .builder-process[data-layout="section-process-itinerary-axis"] .content-copy { grid-column:3;grid-row:1;align-self:center; }
 .builder-process[data-layout="section-process-repair-return-loop"] .builder-structured-list:has(>li:nth-child(5)):not(:has(>li:nth-child(6))) { display:grid;grid-template-columns:minmax(0,2fr) minmax(0,3fr);gap:1.5rem 2rem;border:1px solid currentColor;padding:1.25rem; }
 .builder-process[data-layout="section-process-repair-return-loop"] .builder-entry { margin:0;border:0; }
 .builder-process[data-layout="section-process-repair-return-loop"] .builder-entry:first-child { grid-column:1;grid-row:1; }
 .builder-process[data-layout="section-process-repair-return-loop"] .builder-entry:nth-child(2) { grid-column:2;grid-row:1;border-block-end:1px solid currentColor; }
 .builder-process[data-layout="section-process-repair-return-loop"] .builder-entry:nth-child(3) { grid-column:2;grid-row:2;border-block-end:1px solid currentColor; }
 .builder-process[data-layout="section-process-repair-return-loop"] .builder-entry:nth-child(4) { grid-column:2;grid-row:3; }
 .builder-process[data-layout="section-process-repair-return-loop"] .builder-entry:last-child { grid-column:1;grid-row:3;border-block-start:2px solid currentColor; }
 .builder-process[data-layout="section-process-consignment-running-margin"] .builder-entry { display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:0 2rem; }
 .builder-process[data-layout="section-process-consignment-running-margin"] .builder-entry-copy { display:contents; }
 .builder-process[data-layout="section-process-consignment-running-margin"] .builder-entry::before { grid-column:1;grid-row:1;margin:0;align-self:end; }
 .builder-process[data-layout="section-process-consignment-running-margin"] h3 { grid-column:1;grid-row:2;margin:0; }
 .builder-process[data-layout="section-process-consignment-running-margin"] .content-copy { grid-column:2;grid-row:1/3;align-self:center; }
}

CSS;
 }
}
