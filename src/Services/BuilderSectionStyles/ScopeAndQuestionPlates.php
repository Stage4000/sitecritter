<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Scope-surrounded quotations, purpose-led proposals and independent native answer plates. */
final class ScopeAndQuestionPlates
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"],[data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]){container-type:inline-size;container-name:scope-question;--plate-paper:#f3f1e9;--plate-ink:#172c3a;--plate-muted:#40596b}
[data-builder-block]:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"],[data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) > .shell{max-width:76rem;padding-inline:clamp(16px,4vw,48px);margin-inline:auto}
[data-builder-block]:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"],[data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) :is(h2,h3,p,.content-copy,li,a,summary){min-width:0;max-width:100%;overflow-wrap:anywhere;word-break:normal}
[data-builder-block]:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"],[data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) h2{max-width:19ch;margin:0 0 1.5rem;font-family:var(--sc-text-display-family,Georgia,serif);font-size:var(--sc-text-display-size,clamp(2.35rem,5.7vw,4.7rem));font-weight:500;line-height:1.08;letter-spacing:-.045em}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) > .shell > .content-copy{max-width:66ch;margin:0;font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1.05rem);line-height:1.8}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-pricing-list{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:2.75rem 0 0;padding:0}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-card{display:grid;grid-template-columns:minmax(0,1fr);gap:1rem;align-content:start;width:100%;min-width:0;max-width:100%;margin:0;padding:24px;background:var(--plate-paper);color:var(--plate-ink);--builder-ink:var(--plate-ink);--muted:var(--plate-muted);border:0;border-radius:0;box-shadow:none}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-card > *{min-width:0;max-width:100%;margin:0}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-card h3{font-family:var(--sc-text-heading-family,system-ui,sans-serif);font-size:var(--sc-text-heading-size,1.35rem);font-weight:650;line-height:1.4;letter-spacing:-.02em}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-value{font-family:var(--sc-text-subheading-family,system-ui,sans-serif);font-size:var(--sc-text-subheading-size,1.2rem);font-weight:650;line-height:1.4}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-unit{font-family:var(--sc-text-small-family,system-ui,sans-serif);font-size:var(--sc-text-small-size,.95rem);line-height:1.65}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-card > .content-copy{font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1.05rem);line-height:1.75}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-badge{justify-self:start;align-self:start;margin:0;padding:0 0 .75rem;border:0;border-block-end:3px solid var(--accent);border-radius:0;font-family:var(--sc-text-small-family,system-ui,sans-serif);font-size:var(--sc-text-small-size,.85rem);font-weight:650;line-height:1.5;letter-spacing:.04em}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-features{list-style:none;margin:0;padding:0;font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1rem);line-height:1.7}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-features li{margin:0;padding:1rem 0;border-block-start:1px solid currentColor}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-action{display:inline-flex;align-items:center;justify-content:center;justify-self:start;max-width:100%;min-height:48px;width:auto;margin:.5rem 0 0;padding:.8rem 16px;border:1px solid var(--accent);border-radius:0;background:var(--accent);color:var(--accent-text);font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1rem);font-weight:650;line-height:1.5;white-space:normal;text-align:center}
.builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-action:focus-visible{outline:3px solid var(--plate-ink);outline-offset:4px}
/* Four real scope boundaries surround a quotation; native list semantics remain. */
.builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card{border:1px solid currentColor}
.builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card h3{font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(1.8rem,3.5vw,2.7rem));font-weight:500;line-height:1.15;letter-spacing:-.035em}
/* The complete description, rather than the quote or first inclusion, leads. */
.builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-card{--plate-paper:#183b34;--plate-ink:#f6f2e6;--plate-muted:#dce8df;border-block-start:6px solid var(--accent);border-start-end-radius:3.5rem}
.builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-card > .content-copy{max-width:24ch;padding-block:.75rem 1.5rem;color:var(--plate-ink);font-family:var(--sc-text-display-family,Georgia,serif);font-size:var(--sc-text-display-size,clamp(2rem,4.8vw,3.8rem));font-weight:400;line-height:1.12;letter-spacing:-.035em}
.builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-action{background:#f6f2e6;color:#183b34;border-color:#f6f2e6}
/* Native disclosures retain independent state and their own answer text. */
.builder-faq:is([data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) .builder-faq-entries{display:block;min-width:0;margin:2.5rem 0 0;padding:0}
.builder-faq:is([data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) .builder-faq-entries > details{display:block;width:100%;max-width:100%;min-width:0;margin:0 0 1.5rem;padding:0;border:0;border-radius:0;background:var(--plate-paper);color:var(--plate-ink);--builder-ink:var(--plate-ink);--muted:var(--plate-muted);overflow:visible;box-sizing:border-box}
.builder-faq:is([data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) summary{min-height:48px;margin:0;padding:1.25rem 24px;list-style-position:inside;font-family:var(--sc-text-heading-family,system-ui,sans-serif);font-size:var(--sc-text-heading-size,1.2rem);font-weight:650;line-height:1.5;cursor:pointer;box-sizing:border-box}
.builder-faq:is([data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) summary:focus-visible{outline:3px solid var(--plate-ink);outline-offset:4px}
.builder-faq:is([data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) .content-copy{max-width:none;margin:0;padding:0 24px 1.75rem;color:var(--plate-muted);font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1.05rem);line-height:1.85}
.builder-faq[data-layout="section-faq-question-cover"] .builder-faq-entries > details{border:1px solid var(--plate-ink)}
.builder-faq[data-layout="section-faq-question-cover"] details[open] > summary{position:relative;padding:2rem 60px 2rem 24px;border:0;background:var(--accent);color:var(--accent-text);font-family:var(--sc-text-display-family,Georgia,serif);font-size:var(--sc-text-display-size,clamp(1.8rem,3.8vw,3rem));font-weight:500;line-height:1.15;letter-spacing:-.035em}
.builder-faq[data-layout="section-faq-question-cover"] details[open] > summary::after{content:"";position:absolute;inset-inline-end:24px;inset-block-start:2.25rem;width:20px;height:20px;border:3px solid currentColor;border-radius:50%;box-sizing:border-box;pointer-events:none}
.builder-faq[data-layout="section-faq-question-cover"] details[open] > .content-copy{max-width:72ch;padding-block:2rem;margin-inline:auto}
.builder-faq[data-layout="section-faq-stepped-visit-trail"] .builder-faq-entries > details{border-inline-start:6px solid var(--accent);border-start-end-radius:2.5rem}
.builder-faq[data-layout="section-faq-stepped-visit-trail"] summary{padding-block:1.5rem;font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(1.45rem,2.8vw,2rem));font-weight:500;line-height:1.25;letter-spacing:-.025em}
@supports(grid-template-rows:subgrid){
 @container scope-question (min-width:60em){
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child){grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem 2rem;padding:2rem}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) .builder-price-badge{grid-column:1/-1;grid-row:1}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) h3{grid-column:1/-1;grid-row:2}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) > .content-copy{grid-column:1/-1;grid-row:3;margin-block-end:1rem}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) .builder-price-value{grid-column:2;grid-row:4;align-self:center;justify-self:center;display:flex;align-items:center;justify-content:center;width:11rem;max-width:100%;min-height:11rem;box-sizing:border-box;padding:1rem;border:3px solid var(--accent);border-radius:50%;font-size:var(--sc-text-subheading-size,1.55rem);line-height:1.2;text-align:center}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) .builder-price-unit{grid-column:2;grid-row:5;text-align:center;align-self:start}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) .builder-price-features{display:grid;grid-column:1/-1;grid-row:4/6;grid-template-columns:subgrid;grid-template-rows:subgrid;gap:1rem 2rem;pointer-events:none}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) .builder-price-features li{padding:1rem 0;align-self:center;pointer-events:auto}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) .builder-price-features li:nth-child(1){grid-column:1;grid-row:1}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) .builder-price-features li:nth-child(2){grid-column:3;grid-row:1}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) .builder-price-features li:nth-child(3){grid-column:1;grid-row:2}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) .builder-price-features li:nth-child(4){grid-column:3;grid-row:2}
  .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card:has(.builder-price-features > li:nth-child(4):last-child) .builder-price-action{grid-column:1/-1;grid-row:6;justify-self:center;margin-block-start:1.5rem}
 }
}
@container scope-question (min-width:58em){
 .builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-card{grid-template-columns:minmax(0,1fr) minmax(0,2fr);column-gap:3rem;padding:2.5rem}
 .builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-badge{grid-column:1;grid-row:1}
 .builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-card h3{grid-column:2;grid-row:1;justify-self:end;text-align:end}
 .builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-card > .content-copy{grid-column:1/-1;grid-row:2;max-width:26ch;padding-block:1rem 2rem}
 .builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-value{grid-column:1;grid-row:3;align-self:end}
 .builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-unit{grid-column:1;grid-row:4;align-self:start}
 .builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-features{grid-column:2;grid-row:3/6}
 .builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-action{grid-column:1;grid-row:5;align-self:end}
 .builder-faq[data-layout="section-faq-stepped-visit-trail"] .builder-faq-entries > details{width:52%;margin-block-end:2rem}
 .builder-faq[data-layout="section-faq-stepped-visit-trail"] .builder-faq-entries > details:nth-child(3n+2){margin-inline-start:24%}
 .builder-faq[data-layout="section-faq-stepped-visit-trail"] .builder-faq-entries > details:nth-child(3n){margin-inline-start:48%}
}
@container scope-question (max-width:24em){
 [data-builder-block]:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"],[data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) h2{font-size:var(--sc-text-display-size,clamp(1.7rem,12cqi,4rem))}
 .builder-pricing:is([data-layout="section-pricing-scope-surround"],[data-layout="section-pricing-purpose-headline"]) .builder-price-card{padding:16px}
 .builder-pricing[data-layout="section-pricing-scope-surround"] .builder-price-card h3{font-size:var(--sc-text-heading-size,clamp(1.45rem,10cqi,2.7rem))}
 .builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-card h3{font-size:var(--sc-text-heading-size,1.1rem)}
 .builder-pricing[data-layout="section-pricing-purpose-headline"] .builder-price-card > .content-copy{font-size:var(--sc-text-display-size,clamp(1.5rem,10cqi,3.8rem))}
 .builder-faq:is([data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) summary{padding-inline:16px;font-size:var(--sc-text-heading-size,1.05rem)}
 .builder-faq:is([data-layout="section-faq-question-cover"],[data-layout="section-faq-stepped-visit-trail"]) .content-copy{padding-inline:16px}
 .builder-faq[data-layout="section-faq-question-cover"] details[open] > summary{padding:1.25rem 16px;font-size:var(--sc-text-display-size,clamp(1.3rem,8cqi,3rem))}
 .builder-faq[data-layout="section-faq-question-cover"] details[open] > summary::after{display:none}
}
CSS;
    }
}
