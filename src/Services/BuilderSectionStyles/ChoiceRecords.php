<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

final class ChoiceRecords
{
 public static function css(): string
 {
  return <<<'CSS'
.builder-cards[data-layout="section-cards-scene-caption-choices"] { --choice-paper:#fff; }
.builder-cards[data-layout="section-cards-scene-caption-choices"][data-tone="tint"] { --choice-paper:#edf5fa; }
.builder-cards[data-layout="section-cards-scene-caption-choices"][data-tone="dark"] { --choice-paper:#152a36; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] > .shell { container-type:inline-size;container-name:choice-reading; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-structured-list { display:block;margin:1.5rem 0 0;padding:0;min-width:0; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry { position:relative;display:block;width:auto;max-width:100%;min-width:0;margin:0 0 1.75rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry-copy { min-width:0;padding:0; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry-image { display:block;width:100%;max-width:100%;height:auto;margin:0 0 1rem;object-fit:contain; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry-action { min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] { --choice-paper:#fff; }
.builder-cards[data-layout="section-cards-image-action-cassettes"][data-tone="tint"] { --choice-paper:#edf5fa; }
.builder-cards[data-layout="section-cards-image-action-cassettes"][data-tone="dark"] { --choice-paper:#152a36; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] > .shell { container-type:inline-size;container-name:choice-reading; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-structured-list { display:block;margin:1.5rem 0 0;padding:0;min-width:0; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry { position:relative;display:block;width:auto;max-width:100%;min-width:0;margin:0 0 1.75rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry-copy { min-width:0;padding:0; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry-image { display:block;width:100%;max-width:100%;height:auto;margin:0 0 1rem;object-fit:contain; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry-action { min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] { --choice-paper:#fff; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"][data-tone="tint"] { --choice-paper:#edf5fa; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"][data-tone="dark"] { --choice-paper:#152a36; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] > .shell { container-type:inline-size;container-name:choice-reading; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] .builder-structured-list { display:block;margin:1.5rem 0 0;padding:0;min-width:0; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] .builder-entry { position:relative;display:block;width:auto;max-width:100%;min-width:0;margin:0 0 1.75rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] .builder-entry-copy { min-width:0;padding:0; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] .builder-entry-image { display:block;width:100%;max-width:min(22rem,100%);height:auto;max-height:14rem;margin:0 0 1rem;object-fit:contain; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] .builder-entry-action { min-height:44px;max-width:100%;white-space:normal;overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-checkpoint-signatures"] { --choice-paper:#fff; }
.builder-process[data-layout="section-process-checkpoint-signatures"][data-tone="tint"] { --choice-paper:#edf5fa; }
.builder-process[data-layout="section-process-checkpoint-signatures"][data-tone="dark"] { --choice-paper:#152a36; }
.builder-process[data-layout="section-process-checkpoint-signatures"] > .shell { container-type:inline-size;container-name:choice-reading; }
.builder-process[data-layout="section-process-checkpoint-signatures"] .builder-structured-list { display:block;margin:1.5rem 0 0;padding:0;min-width:0; }
.builder-process[data-layout="section-process-checkpoint-signatures"] .builder-entry { position:relative;display:block;width:auto;max-width:100%;min-width:0;margin:0 0 1.75rem;padding:1.25rem;border:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-process[data-layout="section-process-checkpoint-signatures"] .builder-entry-copy { min-width:0;padding:0; }
.builder-process[data-layout="section-process-checkpoint-signatures"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }

.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry { display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;border:0;padding:0; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry-copy { display:contents; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] h3 { grid-row:1;margin:0; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry-image { grid-column:1;grid-row:2;height:auto;object-fit:cover;margin:0; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .content-copy { grid-column:1;grid-row:3;position:relative;max-width:100%;margin:0;padding:0;box-sizing:border-box; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry-action { grid-row:4;margin:0;justify-self:end; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry:not(:has(>.builder-entry-image)) .content-copy { grid-row:2;width:100%;margin:0;padding:0;background:transparent; }
.builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry:not(:has(>.builder-entry-image)) .builder-entry-action { grid-row:3; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry { display:grid;grid-template-columns:minmax(0,1fr);gap:1rem; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry-copy { display:contents; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] h3 { grid-row:1;margin:0; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] .content-copy { grid-row:2; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry-image { grid-row:3;margin:0; }
.builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry-action { grid-row:4;margin:0;justify-self:start; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] .builder-entry { border:0;padding:0; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] .builder-entry-copy { position:relative;padding:0 1.25rem 1.25rem; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] .builder-entry-copy::before { content:"";position:absolute;inset:.85rem 0 0;border:1px solid currentColor;pointer-events:none; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] h3 { position:relative;display:table;width:fit-content;max-width:100%;box-sizing:border-box;margin:0 0 .75rem;padding:0 .75rem;background:var(--choice-paper); }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] .content-copy { position:relative;display:inline; }
.builder-cards[data-layout="section-cards-outline-enquiry-pockets"] .builder-entry-action { position:relative;display:inline-flex;margin:.5rem 0 0 .35rem;vertical-align:baseline; }
.builder-process[data-layout="section-process-checkpoint-signatures"] .builder-entry { display:grid;grid-template-columns:2.5rem minmax(0,1fr);gap:1rem;border:0;border-block-end:1px solid currentColor;padding:0 0 1.25rem; }
.builder-process[data-layout="section-process-checkpoint-signatures"] .builder-entry-copy { display:contents; }
.builder-process[data-layout="section-process-checkpoint-signatures"] .content-copy { grid-column:1/-1;grid-row:1;max-width:76ch; }
.builder-process[data-layout="section-process-checkpoint-signatures"] .builder-entry::before { grid-column:1;grid-row:2;margin:0; }
.builder-process[data-layout="section-process-checkpoint-signatures"] h3 { grid-column:2;grid-row:2;margin:0;align-self:center; }
@container choice-reading (min-width:48em) {
 .builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry-image { height:100%;min-height:24rem;aspect-ratio:21/9; }
 .builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry:has(>.builder-entry-image) .content-copy { grid-row:2;align-self:end;width:calc(100% - 2rem);max-width:50rem;margin:1rem;padding:1.25rem;background:var(--choice-paper); }
 .builder-cards[data-layout="section-cards-scene-caption-choices"] .builder-entry:has(>.builder-entry-image) .builder-entry-action { grid-row:3; }
 .builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry:has(>.builder-entry-image) { grid-template-columns:repeat(2,minmax(0,1fr));gap:1.25rem 2rem; }
 .builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry:has(>.builder-entry-image) h3 { grid-column:1;grid-row:1;align-self:end; }
 .builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry:has(>.builder-entry-image) .content-copy { grid-column:1;grid-row:2/4; }
 .builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry-image { grid-column:2;grid-row:1/3;align-self:center; }
 .builder-cards[data-layout="section-cards-image-action-cassettes"] .builder-entry:has(>.builder-entry-image) .builder-entry-action { grid-column:2;grid-row:3;justify-self:stretch;width:100%;justify-content:center;text-align:center;margin:0;border-radius:0; }
}

CSS;
 }
}
