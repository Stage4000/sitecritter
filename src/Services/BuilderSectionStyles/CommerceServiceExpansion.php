<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Candidate commerce and service relationships; existing editable fields only. */
final class CommerceServiceExpansion
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-cards[data-layout="section-cards-product-dossiers"] > .shell { container-type:inline-size;container-name:commerce-reading; }
.builder-cards[data-layout="section-cards-product-dossiers"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-cards[data-layout="section-cards-product-dossiers"] .builder-entry { width:auto;max-width:100%;min-width:0;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-cards[data-layout="section-cards-product-dossiers"] :is(h2,h3,.content-copy,strong,span) { overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-product-dossiers"] .builder-entry-copy { min-width:0;padding:0; }
.builder-cards[data-layout="section-cards-product-dossiers"] .builder-entry-image { width:100%;height:auto;object-fit:contain;margin:0 0 1rem; }
.builder-cards[data-layout="section-cards-product-dossiers"] .builder-entry-action { min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-decision-endcaps"] > .shell { container-type:inline-size;container-name:commerce-reading; }
.builder-cards[data-layout="section-cards-decision-endcaps"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-cards[data-layout="section-cards-decision-endcaps"] .builder-entry { width:auto;max-width:100%;min-width:0;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-cards[data-layout="section-cards-decision-endcaps"] :is(h2,h3,.content-copy,strong,span) { overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-decision-endcaps"] .builder-entry-copy { min-width:0;padding:0; }
.builder-cards[data-layout="section-cards-decision-endcaps"] .builder-entry-image { width:100%;height:auto;object-fit:contain;margin:0 0 1rem; }
.builder-cards[data-layout="section-cards-decision-endcaps"] .builder-entry-action { min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-question-signatures"] > .shell { container-type:inline-size;container-name:commerce-reading; }
.builder-cards[data-layout="section-cards-question-signatures"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-cards[data-layout="section-cards-question-signatures"] .builder-entry { width:auto;max-width:100%;min-width:0;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-cards[data-layout="section-cards-question-signatures"] :is(h2,h3,.content-copy,strong,span) { overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-question-signatures"] .builder-entry-copy { min-width:0;padding:0; }
.builder-cards[data-layout="section-cards-question-signatures"] .builder-entry-image { width:100%;height:auto;object-fit:contain;margin:0 0 1rem; }
.builder-cards[data-layout="section-cards-question-signatures"] .builder-entry-action { min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-dispatch-route"] { --route-paper:#fff; }
.builder-process[data-layout="section-process-dispatch-route"][data-tone="tint"] { --route-paper:#edf5fa; }
.builder-process[data-layout="section-process-dispatch-route"][data-tone="dark"] { --route-paper:#152a36; }
.builder-process[data-layout="section-process-dispatch-route"] > .shell { container-type:inline-size;container-name:commerce-reading; }
.builder-process[data-layout="section-process-dispatch-route"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-process[data-layout="section-process-dispatch-route"] .builder-entry { width:auto;max-width:100%;min-width:0;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-process[data-layout="section-process-dispatch-route"] :is(h2,h3,.content-copy,strong,span) { overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-dispatch-route"] .builder-entry-copy { min-width:0;padding:0; }
.builder-process[data-layout="section-process-dispatch-route"] .builder-entry { display:block;position:relative; }
.builder-process[data-layout="section-process-dispatch-route"] .builder-entry::before { display:block;margin:0 0 .75rem; }
.builder-process[data-layout="section-process-release-descent"] > .shell { container-type:inline-size;container-name:commerce-reading; }
.builder-process[data-layout="section-process-release-descent"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-process[data-layout="section-process-release-descent"] .builder-entry { width:auto;max-width:100%;min-width:0;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-process[data-layout="section-process-release-descent"] :is(h2,h3,.content-copy,strong,span) { overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-release-descent"] .builder-entry-copy { min-width:0;padding:0; }
.builder-process[data-layout="section-process-release-descent"] .builder-entry { display:block;position:relative; }
.builder-process[data-layout="section-process-release-descent"] .builder-entry::before { display:block;margin:0 0 .75rem; }
.builder-process[data-layout="section-process-installation-closeout"] > .shell { container-type:inline-size;container-name:commerce-reading; }
.builder-process[data-layout="section-process-installation-closeout"] .builder-structured-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-process[data-layout="section-process-installation-closeout"] .builder-entry { width:auto;max-width:100%;min-width:0;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-process[data-layout="section-process-installation-closeout"] :is(h2,h3,.content-copy,strong,span) { overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-installation-closeout"] .builder-entry-copy { min-width:0;padding:0; }
.builder-process[data-layout="section-process-installation-closeout"] .builder-entry { display:block;position:relative; }
.builder-process[data-layout="section-process-installation-closeout"] .builder-entry::before { display:block;margin:0 0 .75rem; }
.builder-facts[data-layout="section-facts-operating-folio"] > .shell { container-type:inline-size;container-name:commerce-reading; }
.builder-facts[data-layout="section-facts-operating-folio"] .builder-fact-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-facts[data-layout="section-facts-operating-folio"] .builder-fact-list > li { width:auto;max-width:100%;min-width:0;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-facts[data-layout="section-facts-operating-folio"] :is(h2,h3,.content-copy,strong,span) { overflow-wrap:anywhere; }
.builder-facts[data-layout="section-facts-operating-folio"] strong { display:block;font-size:1.2em;line-height:1.4; }
.builder-facts[data-layout="section-facts-operating-folio"] span { display:block;margin:.6rem 0 0;line-height:1.7; }
.builder-facts[data-layout="section-facts-parcel-case"] > .shell { container-type:inline-size;container-name:commerce-reading; }
.builder-facts[data-layout="section-facts-parcel-case"] .builder-fact-list { display:block;min-width:0;margin:1.5rem 0 0;padding:0; }
.builder-facts[data-layout="section-facts-parcel-case"] .builder-fact-list > li { width:auto;max-width:100%;min-width:0;margin:0 0 1.5rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-facts[data-layout="section-facts-parcel-case"] :is(h2,h3,.content-copy,strong,span) { overflow-wrap:anywhere; }
.builder-facts[data-layout="section-facts-parcel-case"] strong { display:block;font-size:1.2em;line-height:1.4; }
.builder-facts[data-layout="section-facts-parcel-case"] span { display:block;margin:.6rem 0 0;line-height:1.7; }

.builder-cards[data-layout="section-cards-product-dossiers"] .builder-entry { display:flow-root; }
.builder-cards[data-layout="section-cards-product-dossiers"] .builder-entry-copy { display:contents; }
.builder-cards[data-layout="section-cards-product-dossiers"] .builder-entry-action { clear:both;float:inline-end; }
.builder-cards[data-layout="section-cards-decision-endcaps"] .builder-entry-copy { display:grid;gap:1rem; }
.builder-cards[data-layout="section-cards-decision-endcaps"] h3 { margin:0; }
.builder-cards[data-layout="section-cards-decision-endcaps"] .builder-entry-action { margin:0;justify-self:start; }
.builder-cards[data-layout="section-cards-question-signatures"] .builder-entry-copy { display:grid;gap:1.25rem; }
.builder-cards[data-layout="section-cards-question-signatures"] .content-copy { grid-row:1;font-size:1.2em;line-height:1.65;max-width:none; }
.builder-cards[data-layout="section-cards-question-signatures"] h3 { grid-row:2;align-self:center;margin:0;padding-block-start:1rem;border-block-start:1px solid currentColor; }
.builder-cards[data-layout="section-cards-question-signatures"] .builder-entry-action { grid-row:3;margin:0;justify-self:start; }
.builder-process[data-layout="section-process-dispatch-route"] .builder-entry { border:0;border-inline-start:2px solid currentColor;padding-inline-start:1.5rem; }
.builder-process[data-layout="section-process-release-descent"] .builder-entry { border:0;border-block-start:2px solid currentColor; }
.builder-process[data-layout="section-process-installation-closeout"] .builder-entry { border:0;border-block-start:1px solid currentColor; }
.builder-process[data-layout="section-process-installation-closeout"] .builder-entry:last-child { border:2px solid currentColor; }
.builder-facts[data-layout="section-facts-operating-folio"] .builder-fact-list > li { border:0;border-block-start:1px solid currentColor;padding:1rem 0;break-inside:avoid; }
.builder-facts[data-layout="section-facts-parcel-case"] .builder-fact-list { border:2px solid currentColor;padding:0 1.25rem 1.25rem; }
.builder-facts[data-layout="section-facts-parcel-case"] .builder-fact-list > li { border:0;margin:0;padding:1rem 0; }
.builder-facts[data-layout="section-facts-parcel-case"] .builder-fact-list > li:first-child { max-width:none;margin:0 -1.25rem 1rem;padding:1.25rem;border-block-end:2px solid currentColor; }
@container commerce-reading (min-width:48em) {
 .builder-cards[data-layout="section-cards-product-dossiers"] .builder-entry-image { float:inline-end;width:34%;margin:0 0 1rem 1.5rem; }
 .builder-cards[data-layout="section-cards-decision-endcaps"] .builder-entry-copy { grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:1.25rem 2rem; }
 .builder-cards[data-layout="section-cards-decision-endcaps"] h3 { grid-column:1/-1; }
 .builder-cards[data-layout="section-cards-decision-endcaps"] .content-copy { grid-column:1; }
 .builder-cards[data-layout="section-cards-decision-endcaps"] .builder-entry-action { grid-column:2;justify-self:stretch;align-self:stretch;text-align:center;justify-content:center;border-inline-start:3px solid currentColor;padding:1.5rem; }
 .builder-cards[data-layout="section-cards-question-signatures"] .builder-entry-copy { grid-template-columns:minmax(0,1fr) minmax(0,max-content); }
 .builder-cards[data-layout="section-cards-question-signatures"] .content-copy { grid-column:1/-1; }
 .builder-cards[data-layout="section-cards-question-signatures"] h3 { grid-column:1; }
 .builder-cards[data-layout="section-cards-question-signatures"] .builder-entry-action { grid-column:2;grid-row:2;align-self:end; }
 .builder-process[data-layout="section-process-dispatch-route"] .builder-structured-list { position:relative;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));grid-auto-rows:1fr;gap:1rem; }
 .builder-process[data-layout="section-process-dispatch-route"] .builder-structured-list > .builder-entry { border:1px solid currentColor;margin:0;background:var(--route-paper);z-index:1; }
 .builder-process[data-layout="section-process-dispatch-route"] .builder-structured-list::before { content:"";position:absolute;inset-inline-start:0;inset-block-start:25%;width:calc(83.333333% + .333333rem);height:50%;border:2px solid currentColor;border-inline-start:0;box-sizing:border-box;pointer-events:none; }
 .builder-process[data-layout="section-process-dispatch-route"] .builder-entry:nth-child(4) { grid-column:3;grid-row:2; }
 .builder-process[data-layout="section-process-dispatch-route"] .builder-entry:nth-child(5) { grid-column:2;grid-row:2; }
 .builder-process[data-layout="section-process-dispatch-route"] .builder-entry:nth-child(6) { grid-column:1;grid-row:2; }
 .builder-process[data-layout="section-process-release-descent"] .builder-entry { width:100%; }
 .builder-process[data-layout="section-process-release-descent"] .builder-entry:nth-child(2) { margin-inline-start:5%;width:95%; }
 .builder-process[data-layout="section-process-release-descent"] .builder-entry:nth-child(3) { margin-inline-start:10%;width:90%; }
 .builder-process[data-layout="section-process-release-descent"] .builder-entry:nth-child(n+4) { margin-inline-start:15%;width:85%; }
 .builder-process[data-layout="section-process-installation-closeout"] .builder-structured-list:has(>li:nth-child(4)):not(:has(>li:nth-child(5))) { display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:1.5rem 2rem; }
 .builder-process[data-layout="section-process-installation-closeout"] .builder-entry:nth-child(-n+3) { grid-column:1;margin:0; }
 .builder-process[data-layout="section-process-installation-closeout"] .builder-entry:last-child { grid-column:2;grid-row:1/4;margin:0;align-content:center; }
 .builder-facts[data-layout="section-facts-operating-folio"] .builder-fact-list { columns:2;column-gap:3rem;column-rule:1px solid currentColor; }
 .builder-facts[data-layout="section-facts-parcel-case"] .builder-fact-list > li:first-child { display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:1.5rem; }
 .builder-facts[data-layout="section-facts-parcel-case"] .builder-fact-list > li:first-child span { margin:0; }
 .builder-facts[data-layout="section-facts-parcel-case"] .builder-fact-list > li:not(:first-child) { margin-inline-start:25%; }
}

CSS;
    }
}
