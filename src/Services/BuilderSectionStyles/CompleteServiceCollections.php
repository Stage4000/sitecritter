<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Complete illustrated services, commercial proposals and native visitor reference collections. */
final class CompleteServiceCollections
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"],[data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"],[data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"],[data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]){container-type:inline-size;container-name:service-collection;--collection-paper:#f3f1e8;--collection-ink:#172c3a;--collection-muted:#40596b}
[data-builder-block]:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"],[data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"],[data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"],[data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) > .shell{max-width:78rem;padding-inline:clamp(16px,4vw,48px);margin-inline:auto}
[data-builder-block]:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"],[data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"],[data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"],[data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) > .shell > h2{max-width:22ch;margin:0 0 1.5rem;font-family:var(--sc-text-display-family,Georgia,serif);font-size:var(--sc-text-display-size,clamp(2.3rem,5.7vw,4.7rem));font-weight:500;line-height:1.08;letter-spacing:-.045em}
[data-builder-block]:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"],[data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"],[data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"],[data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) :is(h3,p,li,summary,strong,span,a,.content-copy){min-width:0;max-width:100%;overflow-wrap:anywhere;word-break:normal}
/* Broad illustrated services: ordinary typed cards, complete native actions. */
.builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-structured-list{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:2.5rem 0 0;padding:0}
.builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-entry{display:flex;flex-direction:column;width:100%;min-width:0;max-width:100%;margin:0;padding:0;background:var(--collection-paper);color:var(--collection-ink);--builder-ink:var(--collection-ink);--muted:var(--collection-muted);border:1px solid currentColor;border-radius:0;overflow:visible}
.builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-entry-image{display:block;width:100%;height:auto;max-width:100%;min-width:0;margin:0;border-radius:0;aspect-ratio:auto;object-fit:contain;box-shadow:none}
.builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-entry-copy{display:flex;flex-direction:column;gap:1.25rem;flex:1;min-width:0;margin:0;padding:24px}
.builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-entry h3{margin:0;font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,2rem);font-weight:500;line-height:1.12;letter-spacing:-.035em}
.builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-entry .content-copy{margin:0;max-width:none;font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1.03rem);line-height:1.8}
.builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-entry-action,.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-action{display:inline-flex;align-items:center;justify-content:center;min-height:48px;max-width:100%;width:auto;margin:0;padding:.85rem 14px;border:1px solid var(--accent);border-radius:0;background:var(--accent);color:var(--accent-text);font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1rem);font-weight:650;line-height:1.5;white-space:normal;text-align:center;text-decoration:none;box-sizing:border-box}
.builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-entry-action{margin-block-start:auto;align-self:stretch}
.builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-entry-action:focus-visible,.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-action:focus-visible{outline:3px solid var(--builder-ink);outline-offset:4px}
.builder-cards[data-layout="section-cards-illustrated-service-deck"] .builder-entry::before{content:"";display:block;height:6px;background:var(--accent)}
.builder-cards[data-layout="section-cards-scene-title-tiles"] .builder-entry{border:0;border-block-end:5px solid var(--accent)}
/* Complete commercial cards retain all editable quotation and scope fields. */
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) > .shell > .content-copy{max-width:66ch;margin:0;font-size:var(--sc-text-body-size,1.08rem);line-height:1.8}
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-pricing-list{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:2.5rem 0 0;padding:0}
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-card{display:flex;flex-direction:column;gap:1rem;width:100%;min-width:0;max-width:100%;margin:0;padding:24px;border:1px solid currentColor;border-block-start:6px solid var(--accent);border-radius:0;background:var(--collection-paper);color:var(--collection-ink);--builder-ink:var(--collection-ink);--muted:var(--collection-muted)}
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-card > *{max-width:100%;min-width:0;margin:0}
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-card h3{font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(2rem,4vw,3rem));font-weight:500;line-height:1.12;letter-spacing:-.035em}
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-value{font-family:var(--sc-text-subheading-family,system-ui,sans-serif);font-size:var(--sc-text-subheading-size,1.5rem);font-weight:650;line-height:1.3}
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-unit{font-family:var(--sc-text-small-family,system-ui,sans-serif);font-size:var(--sc-text-small-size,.95rem);line-height:1.65}
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-badge{align-self:start;max-width:100%;margin:0;padding:0 0 .75rem;border:0;border-block-end:1px solid currentColor;border-radius:0;font-size:var(--sc-text-small-size,.85rem);font-weight:650;line-height:1.5;letter-spacing:.035em}
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-card > .content-copy{max-width:none;font-size:var(--sc-text-body-size,1.03rem);line-height:1.8}
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-features{list-style:none;max-width:100%;margin:0;padding:0;font-size:var(--sc-text-body-size,1rem);line-height:1.7}
.builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-features li{margin:0;padding:.9rem 0;border-block-start:1px solid currentColor}
.builder-pricing[data-layout="section-pricing-consultation-duo"] .builder-price-action{margin-block-start:auto;width:100%}
.builder-pricing[data-layout="section-pricing-consultation-duo"] .builder-price-card--featured{--collection-paper:#183b34;--collection-ink:#f6f2e6;--collection-muted:#dce8df;border-start-end-radius:3.5rem}
.builder-pricing[data-layout="section-pricing-proposal-panels"] .builder-price-card{border:0;border-block-start:6px solid var(--accent)}
/* Native questions and answers remain independent, source-ordered disclosures. */
.builder-faq:is([data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"]) .builder-faq-entries{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:2.5rem 0 0;padding:0;align-items:start}
.builder-faq:is([data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"]) .builder-faq-entries > details{display:block;position:relative;width:100%;min-width:0;max-width:100%;margin:0;padding:0;border:1px solid currentColor;border-radius:0;background:var(--collection-paper);color:var(--collection-ink);--builder-ink:var(--collection-ink);--muted:var(--collection-muted);box-sizing:border-box}
.builder-faq:is([data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"]) summary{min-height:48px;margin:0;padding:24px;list-style-position:inside;font-family:var(--sc-text-heading-family,system-ui,sans-serif);font-size:var(--sc-text-heading-size,1.35rem);font-weight:650;line-height:1.4;cursor:pointer;box-sizing:border-box}
.builder-faq:is([data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"]) summary:focus-visible{outline:3px solid var(--builder-ink);outline-offset:4px}
.builder-faq:is([data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"]) .content-copy{max-width:none;margin:0;padding:0 24px 24px;font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1.03rem);line-height:1.8}
.builder-faq[data-layout="section-faq-question-card-grid"] .builder-faq-entries > details{border-block-start:6px solid var(--accent);border-start-end-radius:2.5rem}
.builder-faq[data-layout="section-faq-answer-reading-sheets"] .builder-faq-entries > details{--collection-paper:#183b34;--collection-ink:#f6f2e6;--collection-muted:#dce8df;border:0}
.builder-faq[data-layout="section-faq-answer-reading-sheets"] summary{padding-inline-start:64px;font-size:var(--sc-text-small-size,1rem);font-weight:650;border-block-end:1px solid currentColor}
.builder-faq[data-layout="section-faq-answer-reading-sheets"] summary::before{content:"";position:absolute;inset-inline-start:24px;inset-block-start:26px;width:16px;height:16px;border:3px solid var(--accent);border-radius:50%;box-sizing:border-box}
.builder-faq[data-layout="section-faq-answer-reading-sheets"] .content-copy{max-width:52ch;margin-inline:auto;padding-block:2rem;font-family:var(--sc-text-display-family,Georgia,serif);font-size:var(--sc-text-display-size,clamp(1.4rem,3vw,2rem));font-weight:400;line-height:1.5;letter-spacing:-.02em;color:var(--collection-ink)}
/* Qualitative facts: complete reference tiles and broad planning posters. */
.builder-facts:is([data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) .builder-fact-list{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:2.5rem 0 0;padding:0;list-style:none}
.builder-facts:is([data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) .builder-fact-list > li{display:flex;flex-direction:column;position:relative;width:100%;min-width:0;max-width:100%;margin:0;padding:24px;border:0;border-radius:0;background:var(--collection-paper);color:var(--collection-ink);box-sizing:border-box}
.builder-facts:is([data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) .builder-fact-list strong{display:block;max-width:100%;min-width:0;margin:0 0 1.5rem;font-family:var(--sc-text-display-family,Georgia,serif);font-size:var(--sc-text-display-size,clamp(2.3rem,5vw,3.8rem));font-weight:500;line-height:1.14;letter-spacing:-.045em}
.builder-facts:is([data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) .builder-fact-list span{display:block;max-width:100%;min-width:0;margin:0;font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1.08rem);line-height:1.8}
.builder-facts[data-layout="section-facts-enquiry-signal-tiles"] .builder-fact-list > li{padding-block-start:3.25rem;border-block-end:5px solid var(--accent)}
.builder-facts[data-layout="section-facts-enquiry-signal-tiles"] .builder-fact-list > li::before{content:"";position:absolute;inset-inline-end:24px;inset-block-start:24px;width:16px;height:16px;background:var(--accent);border-radius:50%}
.builder-facts[data-layout="section-facts-planning-diptych"] .builder-fact-list > li{padding:2rem}
.builder-facts[data-layout="section-facts-planning-diptych"] .builder-fact-list > li::before{content:"";display:block;width:48px;height:48px;margin-block-end:2.5rem;border:6px solid var(--accent);border-radius:50%;box-sizing:border-box}
.builder-facts[data-layout="section-facts-planning-diptych"] .builder-fact-list > li:nth-child(even){--collection-paper:#183b34;--collection-ink:#f6f2e6}
.builder-facts[data-layout="section-facts-planning-diptych"] .builder-fact-list strong{font-size:var(--sc-text-display-size,clamp(2.6rem,6.3vw,4.8rem));max-width:11ch}
@container service-collection (min-width:42em){
 .builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-structured-list{grid-template-columns:repeat(2,minmax(0,1fr))}
 .builder-cards[data-layout="section-cards-scene-title-tiles"] .builder-entry:has(>img){display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem}
 .builder-cards[data-layout="section-cards-scene-title-tiles"] .builder-entry:has(>img) .builder-entry-copy{display:contents}
 .builder-cards[data-layout="section-cards-scene-title-tiles"] .builder-entry:has(>img) > img{grid-column:1;grid-row:1;align-self:stretch;height:100%;min-height:16rem;object-fit:contain}
 .builder-cards[data-layout="section-cards-scene-title-tiles"] .builder-entry:has(>img) h3{grid-column:1;grid-row:1;align-self:end;position:relative;z-index:1;margin:16px;padding:16px;background:var(--collection-paper);width:calc(100% - 32px);box-sizing:border-box;font-size:var(--sc-text-heading-size,2.2rem)}
 .builder-cards[data-layout="section-cards-scene-title-tiles"] .builder-entry:has(>img) .content-copy{grid-column:1;grid-row:2;padding-inline:24px}
 .builder-cards[data-layout="section-cards-scene-title-tiles"] .builder-entry:has(>img) .builder-entry-action{grid-column:1;grid-row:3;margin:0 24px 24px;justify-self:stretch;align-self:end}
 .builder-faq[data-layout="section-faq-question-card-grid"] .builder-faq-entries{grid-template-columns:repeat(2,minmax(0,1fr))}
 .builder-facts:is([data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) .builder-fact-list:has(>li:nth-child(2)){grid-template-columns:repeat(2,minmax(0,1fr))}
 .builder-facts:is([data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) .builder-fact-list > li:last-child:nth-child(odd){grid-column:1/-1}
}
@container service-collection (min-width:60em){
 .builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-structured-list{grid-template-columns:repeat(3,minmax(0,1fr))}
 .builder-pricing[data-layout="section-pricing-consultation-duo"] .builder-pricing-list{grid-template-columns:repeat(2,minmax(0,1fr))}
 .builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-card{padding:2rem}
 .builder-pricing[data-layout="section-pricing-proposal-panels"] .builder-price-card{flex-direction:row;flex-wrap:wrap;gap:1.25rem 2rem}
 .builder-pricing[data-layout="section-pricing-proposal-panels"] .builder-price-badge{flex:0 0 100%;border-block-end:1px solid currentColor}
 .builder-pricing[data-layout="section-pricing-proposal-panels"] .builder-price-card h3{flex:1 1 60%;font-size:var(--sc-text-heading-size,3.3rem)}
 .builder-pricing[data-layout="section-pricing-proposal-panels"] .builder-price-value{flex:1 1 30%;align-self:center;text-align:end}
 .builder-pricing[data-layout="section-pricing-proposal-panels"] .builder-price-unit{flex:0 0 100%;text-align:end}
 .builder-pricing[data-layout="section-pricing-proposal-panels"] .builder-price-card > .content-copy{flex:0 0 100%;font-size:var(--sc-text-body-size,1.15rem)}
 .builder-pricing[data-layout="section-pricing-proposal-panels"] .builder-price-features{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1.5rem;flex:0 0 100%}
 .builder-pricing[data-layout="section-pricing-proposal-panels"] .builder-price-features li{padding-block:1rem}
 .builder-pricing[data-layout="section-pricing-proposal-panels"] .builder-price-action{margin-inline-start:auto}
 .builder-faq[data-layout="section-faq-answer-reading-sheets"] .content-copy{padding:2.5rem}
}
@container service-collection (max-width:24em){
 [data-builder-block]:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"],[data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"],[data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"],[data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) > .shell > h2{font-size:var(--sc-text-display-size,clamp(1.7rem,12cqi,4rem))}
 .builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-entry-copy{padding:16px}
 .builder-cards:is([data-layout="section-cards-illustrated-service-deck"],[data-layout="section-cards-scene-title-tiles"]) .builder-entry h3{font-size:var(--sc-text-heading-size,clamp(1.25rem,9cqi,2rem))}
 .builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-card{padding:16px}
 .builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-card h3{font-size:var(--sc-text-heading-size,clamp(1.4rem,10cqi,3rem))}
 .builder-pricing:is([data-layout="section-pricing-consultation-duo"],[data-layout="section-pricing-proposal-panels"]) .builder-price-value{font-size:var(--sc-text-subheading-size,1.15rem)}
 .builder-faq:is([data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"]) summary{padding:16px;font-size:var(--sc-text-heading-size,1.05rem)}
 .builder-faq:is([data-layout="section-faq-question-card-grid"],[data-layout="section-faq-answer-reading-sheets"]) .content-copy{padding-inline:16px}
 .builder-faq[data-layout="section-faq-answer-reading-sheets"] summary{padding-inline-start:48px}
 .builder-faq[data-layout="section-faq-answer-reading-sheets"] summary::before{inset-inline-start:16px;inset-block-start:20px}
 .builder-faq[data-layout="section-faq-answer-reading-sheets"] .content-copy{font-size:var(--sc-text-display-size,1.05rem)}
 .builder-facts:is([data-layout="section-facts-enquiry-signal-tiles"],[data-layout="section-facts-planning-diptych"]) .builder-fact-list > li{padding-inline:16px}
 .builder-facts[data-layout="section-facts-enquiry-signal-tiles"] .builder-fact-list strong{font-size:var(--sc-text-display-size,clamp(1.5rem,10cqi,3.8rem))}
 .builder-facts[data-layout="section-facts-planning-diptych"] .builder-fact-list strong{font-size:var(--sc-text-display-size,clamp(1.7rem,12cqi,4.8rem))}
}
CSS;
    }
}
