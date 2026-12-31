<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Field-led writing chapters, parallel enquiry lanes and a native closing seal. */
final class WritingInvitations
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"],[data-layout="section-cta-conversation-seal"]){container-type:inline-size;container-name:writing-invitation;--writing-paper:#f4f2e9;--writing-line:#748399}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"],[data-layout="section-cta-conversation-seal"]) > .shell{max-width:76rem;padding-inline:clamp(16px,4vw,48px);margin-inline:auto}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"],[data-layout="section-cta-conversation-seal"]) :is(h2,.content-copy,label,.small-note,button,a){min-width:0;max-width:100%;overflow-wrap:anywhere;word-break:normal}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-shell{display:block;min-width:0;max-width:none;margin:0}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-shell > div:first-child{min-width:0;max-width:none;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) h2{max-width:18ch;margin:0 0 1.5rem;font-family:var(--sc-text-display-family,Georgia,serif);font-size:var(--sc-text-display-size,clamp(2.4rem,5.8vw,4.8rem));font-weight:500;line-height:1.08;letter-spacing:-.045em}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-shell > div:first-child > .content-copy{max-width:64ch;margin:0;font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1.05rem);line-height:1.8}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-form{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;max-width:100%;margin:2.5rem 0 0;padding:24px;background:var(--writing-paper);color:#172c3a;--muted:#40596b;--builder-ink:#172c3a;border:0;border-radius:0;box-shadow:none}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-form label{display:grid;grid-template-columns:minmax(0,1fr);gap:.6rem;align-content:start;min-width:0;width:auto;max-width:100%;margin:0;padding:0;font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1rem);color:#172c3a}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-form label :is(input,textarea){width:100%;max-width:100%;min-width:0;min-height:48px;margin:0;padding:.8rem 12px;border:1px solid var(--writing-line);border-radius:0;background:#fff;color:#172c3a;font:inherit;line-height:1.5;box-sizing:border-box}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-form textarea{min-height:10em;resize:vertical}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-form > .small-note{min-width:0;max-width:70ch;margin:0;padding:0;font-family:var(--sc-text-small-family,system-ui,sans-serif);font-size:var(--sc-text-small-size,.95rem);line-height:1.75;color:#40596b}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-form > button{justify-self:start;max-width:100%;min-width:0;min-height:48px;margin:0;padding:.85rem 16px;border:1px solid var(--accent);border-radius:0;background:var(--accent);color:var(--accent-text);font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1rem);font-weight:650;line-height:1.5;white-space:normal}
[data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-form :is(input,textarea,button):focus-visible{outline:3px solid #172c3a;outline-offset:4px}
/* Each label is a chapter; no invented stages or extra form controls. */
[data-builder-block][data-layout="section-form-field-chapters"] .contact-form{gap:0;padding-block:0}
[data-builder-block][data-layout="section-form-field-chapters"] .contact-form > label{position:relative;gap:1rem;padding-block:1.75rem;border-block-start:1px solid var(--writing-line)}
[data-builder-block][data-layout="section-form-field-chapters"] .contact-form > label:first-of-type{border-block-start:.4rem solid var(--accent)}
[data-builder-block][data-layout="section-form-field-chapters"] .contact-form:not(:has(> .contact-choice)) > label > span{padding-inline-end:40px}
[data-builder-block][data-layout="section-form-field-chapters"] .contact-form > label > span{font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(1.8rem,4vw,3rem));font-weight:400;line-height:1.2;letter-spacing:-.035em}
[data-builder-block][data-layout="section-form-field-chapters"]#contact .contact-form .message-limit{display:block;margin:.4rem 0 0;font:400 .95rem/1.5 var(--sc-text-body-family,system-ui,sans-serif);letter-spacing:normal}
[data-builder-block][data-layout="section-form-field-chapters"] .contact-form:not(:has(> .contact-choice)) > label::after{content:"";position:absolute;inset-inline-end:0;inset-block-start:2rem;width:24px;height:24px;border:4px solid var(--accent);border-radius:50%;box-sizing:border-box;pointer-events:none}
[data-builder-block][data-layout="section-form-field-chapters"] .contact-form > label input{max-width:48rem;border-width:0 0 1px;background:transparent}
[data-builder-block][data-layout="section-form-field-chapters"] .contact-form > .small-note{padding-block:.5rem 1.5rem}
[data-builder-block][data-layout="section-form-field-chapters"] .contact-form > button{margin-block-end:1.75rem}
/* All contact fields open in parallel beside the complete writing lane. */
[data-builder-block][data-layout="section-form-parallel-reply-lanes"] .contact-form{border-block-start:8px solid var(--accent);border-start-end-radius:3.5rem}
[data-builder-block][data-layout="section-form-parallel-reply-lanes"] .contact-form label > span{font-weight:650;line-height:1.5}
[data-builder-block][data-layout="section-form-parallel-reply-lanes"] .contact-form > .small-note{padding-block-start:1rem;border-block-start:1px solid var(--writing-line)}
/* A complete framed letter meets its actual enquiry link at the closing edge. */
.builder-cta[data-layout="section-cta-conversation-seal"] > .shell.row{display:grid;grid-template-columns:minmax(0,1fr);gap:0;justify-items:center;align-items:start;margin-block:0}
.builder-cta[data-layout="section-cta-conversation-seal"] > .shell.row > *{width:auto;min-width:0;max-width:100%;margin:0}
.builder-cta[data-layout="section-cta-conversation-seal"] .builder-block-copy{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;position:relative;width:100%;padding:24px 24px 5rem;border:2px solid currentColor;box-sizing:border-box}
.builder-cta[data-layout="section-cta-conversation-seal"] .builder-block-copy::before{content:"";display:block;width:3.75rem;height:.5rem;background:var(--accent)}
.builder-cta[data-layout="section-cta-conversation-seal"] h2{max-width:15ch;margin:0;font-family:var(--sc-text-display-family,system-ui,sans-serif);font-size:var(--sc-text-display-size,clamp(2.45rem,5.9vw,4.8rem));font-weight:600;line-height:1.05;letter-spacing:-.055em}
.builder-cta[data-layout="section-cta-conversation-seal"] .content-copy{max-width:47ch;margin:0;font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1.05rem);line-height:1.8}
.builder-cta[data-layout="section-cta-conversation-seal"] > .shell.row > .builder-cta-button{display:flex;align-items:center;justify-content:center;position:relative;width:min(100%,15rem);min-height:0;aspect-ratio:1;box-sizing:border-box;justify-self:center;max-width:100%;margin:-3rem 0 0;padding:24px;border:8px solid var(--seal-paper,#fff);border-radius:50%;background:var(--accent);color:var(--accent-text);font-family:var(--sc-text-heading-family,system-ui,sans-serif);font-size:var(--sc-text-heading-size,1.3rem);font-weight:650;line-height:1.35;letter-spacing:-.02em;text-decoration:none;text-align:center;white-space:normal}
.builder-cta[data-layout="section-cta-conversation-seal"][data-tone="tint"]{--seal-paper:#edf5fa}
.builder-cta[data-layout="section-cta-conversation-seal"][data-tone="dark"]{--seal-paper:#152a36}
.builder-cta[data-layout="section-cta-conversation-seal"] .builder-cta-button:hover{text-decoration:underline;text-underline-offset:.15em}
.builder-cta[data-layout="section-cta-conversation-seal"] .builder-cta-button:focus-visible{outline:3px solid var(--builder-ink);outline-offset:4px}
@container writing-invitation (min-width:58em){
 [data-builder-block][data-layout="section-form-field-chapters"] .contact-shell > div:first-child{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:1.5rem 3rem;align-items:start}
 [data-builder-block][data-layout="section-form-field-chapters"] .contact-shell > div:first-child > h2{grid-column:1;grid-row:1;margin:0}
 [data-builder-block][data-layout="section-form-field-chapters"] .contact-shell > div:first-child > .content-copy{grid-column:2;grid-row:1;padding-block-start:.5rem}
 [data-builder-block][data-layout="section-form-field-chapters"] .contact-shell > div:first-child > .small-note{grid-column:1/-1;margin:0}
 [data-builder-block][data-layout="section-form-field-chapters"] .contact-form{padding-inline:2.5rem}
 [data-builder-block][data-layout="section-form-field-chapters"] label:has(input[name="name"]) input,[data-builder-block][data-layout="section-form-field-chapters"] label:has(input[name="phone"]) input{max-width:36rem}
 [data-builder-block][data-layout="section-form-parallel-reply-lanes"] .contact-form{grid-template-columns:minmax(0,1fr) minmax(0,1.2fr) minmax(0,1fr) minmax(0,2.1fr);gap:1.5rem 1rem;padding:2rem}
 [data-builder-block][data-layout="section-form-parallel-reply-lanes"] label:has(input[name="name"]){grid-column:1;grid-row:1}
 [data-builder-block][data-layout="section-form-parallel-reply-lanes"] label:has(input[name="email"]){grid-column:2;grid-row:1}
 [data-builder-block][data-layout="section-form-parallel-reply-lanes"] label:has(input[name="phone"]){grid-column:3;grid-row:1}
 [data-builder-block][data-layout="section-form-parallel-reply-lanes"] label:has(textarea){grid-column:4;grid-row:1/3}
 [data-builder-block][data-layout="section-form-parallel-reply-lanes"] .contact-form > .small-note{grid-column:1/4;grid-row:2;align-self:start}
 [data-builder-block][data-layout="section-form-parallel-reply-lanes"] .contact-form > button{grid-column:1/-1;grid-row:3;justify-self:end}
 [data-builder-block][data-layout="section-form-parallel-reply-lanes"] .contact-form:not(:has(input[name="phone"])){grid-template-columns:minmax(0,1fr) minmax(0,1.2fr) minmax(0,1.5fr)}
 [data-builder-block][data-layout="section-form-parallel-reply-lanes"] .contact-form:not(:has(input[name="phone"])) label:has(textarea){grid-column:3}
 [data-builder-block][data-layout="section-form-parallel-reply-lanes"] .contact-form:not(:has(input[name="phone"])) > .small-note{grid-column:1/3}
 .builder-cta[data-layout="section-cta-conversation-seal"] .builder-block-copy{grid-template-columns:minmax(0,6fr) minmax(0,5fr);column-gap:3rem;padding:3rem 3rem 5rem}
 .builder-cta[data-layout="section-cta-conversation-seal"] .builder-block-copy::before{grid-column:1/-1}
 .builder-cta[data-layout="section-cta-conversation-seal"] h2{grid-column:1;grid-row:2}
 .builder-cta[data-layout="section-cta-conversation-seal"] .content-copy{grid-column:2;grid-row:2}
}
@container writing-invitation (max-width:24em){
 [data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) h2{font-size:var(--sc-text-display-size,clamp(1.7rem,12cqi,4rem))}
 [data-builder-block]:is([data-layout="section-form-field-chapters"],[data-layout="section-form-parallel-reply-lanes"]) .contact-form{padding-inline:16px}
 [data-builder-block][data-layout="section-form-field-chapters"] .contact-form > label > span{font-size:var(--sc-text-heading-size,clamp(1.65rem,9cqi,3rem))}
 .builder-cta[data-layout="section-cta-conversation-seal"] .builder-block-copy{padding-inline:16px}
 .builder-cta[data-layout="section-cta-conversation-seal"] h2{font-size:var(--sc-text-display-size,clamp(1.7rem,12cqi,4rem))}
 .builder-cta[data-layout="section-cta-conversation-seal"] > .shell.row > .builder-cta-button{font-size:var(--sc-text-heading-size,clamp(1rem,6.5cqi,1.3rem));padding-inline:16px}
}
CSS;
    }
}
