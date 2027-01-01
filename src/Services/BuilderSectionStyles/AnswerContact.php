<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;
final class AnswerContact
{
 public static function css(): string
 {
  return <<<'CSS'
.builder-faq[data-layout="section-faq-question-chapters"] { container-type:inline-size;container-name:answer-contact; }
.builder-faq[data-layout="section-faq-question-chapters"] h2 { margin:0;font-size:1.125em;line-height:1.6;letter-spacing:0; }
.builder-faq[data-layout="section-faq-question-chapters"] .builder-faq-entries { display:block;margin:1.5rem 0 0;padding:0;min-width:0; }
.builder-faq[data-layout="section-faq-question-chapters"] .builder-faq-entries > details { display:block;width:100%;max-width:100%;min-width:0;margin:0;padding:0;border:0;border-block-start:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-faq[data-layout="section-faq-question-chapters"] summary { min-height:48px;margin:0;padding:1.35rem .25rem;list-style:none;font-size:clamp(1.18rem,2.65cqi,1.7rem);line-height:1.32;letter-spacing:-.02em;overflow-wrap:anywhere;cursor:pointer;display:flex;align-items:center;justify-content:space-between;gap:min(1.25rem,4cqi); }
.builder-faq[data-layout="section-faq-question-chapters"] summary::-webkit-details-marker { display:none; }
.builder-faq[data-layout="section-faq-question-chapters"] summary::after { content:"";flex:none;width:1.4em;height:1.4em;border:1px solid currentColor;border-radius:50%;background:linear-gradient(currentColor 0 0) center/.62em 2px no-repeat,linear-gradient(currentColor 0 0) center/2px .62em no-repeat; }
.builder-faq[data-layout="section-faq-question-chapters"] details[open] summary::after { background-size:.62em 2px,0 0; }
@media (forced-colors:active) {
 .builder-faq[data-layout="section-faq-question-chapters"] summary { display:list-item;list-style:revert;list-style-position:inside; }
 .builder-faq[data-layout="section-faq-question-chapters"] summary::after { display:none; }
}
.builder-faq[data-layout="section-faq-question-chapters"] .content-copy { max-width:70ch;margin:0 0 1.75rem auto;padding:.5rem .25rem 1rem;line-height:1.8;overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-question-chapters"] summary:focus-visible { outline:3px solid var(--builder-ink,currentColor);outline-offset:3px; }
[data-builder-block][data-layout="section-form-title-reading-margin"] { container-type:inline-size;container-name:answer-contact; }
[data-builder-block][data-layout="section-form-title-reading-margin"] .contact-shell { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;max-width:none;margin:0; }
[data-builder-block][data-layout="section-form-title-reading-margin"] .contact-shell > div:first-child { min-width:0;max-width:none;margin:0;padding:0; }
[data-builder-block][data-layout="section-form-title-reading-margin"] .contact-shell h2 { margin:0 0 1rem;line-height:1.3;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-title-reading-margin"] .contact-shell > div:first-child > .content-copy { margin:0;max-width:74ch;line-height:1.8;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-title-reading-margin"] .contact-form { display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;min-width:0;max-width:100%;margin:0;padding:0;background:transparent;box-shadow:none; }
[data-builder-block][data-layout="section-form-title-reading-margin"] .contact-form label { display:grid;align-content:start;gap:.5rem;min-width:0;width:auto;max-width:100%;margin:0;padding:0;font-size:1em;color:var(--builder-ink); }
[data-builder-block][data-layout="section-form-title-reading-margin"] .contact-form label :is(input,textarea) { width:100%;max-width:100%;min-width:0;min-height:44px;box-sizing:border-box;font:inherit;color:var(--muted); }
[data-builder-block][data-layout="section-form-title-reading-margin"] .contact-form textarea { min-height:12em;resize:vertical; }
[data-builder-block][data-layout="section-form-title-reading-margin"] .contact-form > .small-note { min-width:0;max-width:100%;margin:0;padding:0;font-size:1em;line-height:1.7;color:var(--builder-ink);overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-title-reading-margin"] .contact-form > button { min-height:44px;min-width:0;width:fit-content;max-width:100%;margin:0;font:inherit;font-weight:700;white-space:normal; }
[data-builder-block][data-layout="section-form-handling-preface"] { container-type:inline-size;container-name:answer-contact; }
[data-builder-block][data-layout="section-form-handling-preface"] .contact-shell { display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;max-width:none;margin:0; }
[data-builder-block][data-layout="section-form-handling-preface"] .contact-shell > div:first-child { min-width:0;max-width:none;margin:0;padding:0; }
[data-builder-block][data-layout="section-form-handling-preface"] .contact-shell h2 { margin:0 0 1rem;line-height:1.3;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-handling-preface"] .contact-shell > div:first-child > .content-copy { margin:0;max-width:74ch;line-height:1.8;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-handling-preface"] .contact-form { display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;min-width:0;max-width:100%;margin:0;padding:0;background:transparent;box-shadow:none; }
[data-builder-block][data-layout="section-form-handling-preface"] .contact-form label { display:grid;align-content:start;gap:.5rem;min-width:0;width:auto;max-width:100%;margin:0;padding:0;font-size:1em;color:var(--builder-ink); }
[data-builder-block][data-layout="section-form-handling-preface"] .contact-form label :is(input,textarea) { width:100%;max-width:100%;min-width:0;min-height:44px;box-sizing:border-box;font:inherit;color:var(--muted); }
[data-builder-block][data-layout="section-form-handling-preface"] .contact-form textarea { min-height:12em;resize:vertical; }
[data-builder-block][data-layout="section-form-handling-preface"] .contact-form > .small-note { min-width:0;max-width:100%;margin:0;padding:0;font-size:1em;line-height:1.7;color:var(--builder-ink);overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-handling-preface"] .contact-form > button { min-height:44px;min-width:0;width:fit-content;max-width:100%;margin:0;font:inherit;font-weight:700;white-space:normal; }
@container answer-contact (min-width:64em) {
 .builder-faq[data-layout="section-faq-question-chapters"] .content-copy { padding-inline-start:1.5rem;border-inline-start:2px solid currentColor; }
 [data-builder-block][data-layout="section-form-title-reading-margin"] .contact-shell { grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:1.5rem 3rem;align-items:start; }
 [data-builder-block][data-layout="section-form-title-reading-margin"] .contact-shell > div:first-child { display:contents; }
 [data-builder-block][data-layout="section-form-title-reading-margin"] .contact-shell h2 { grid-column:1;grid-row:1/3;margin:0;font-size:2em; }
 [data-builder-block][data-layout="section-form-title-reading-margin"] .contact-shell > div:first-child > .content-copy { grid-column:2;grid-row:1; }
 [data-builder-block][data-layout="section-form-title-reading-margin"] .contact-form { grid-column:2;grid-row:2;grid-template-columns:repeat(2,minmax(0,1fr)); }
 [data-builder-block][data-layout="section-form-title-reading-margin"] label:has(input[name="phone"]),
 [data-builder-block][data-layout="section-form-title-reading-margin"] label:has(textarea[name="message"]) { grid-column:1/-1; }
 [data-builder-block][data-layout="section-form-title-reading-margin"] .contact-form > button { justify-self:end;align-self:end; }
 [data-builder-block][data-layout="section-form-handling-preface"] .contact-shell { grid-template-columns:repeat(6,minmax(0,1fr));gap:1.5rem 2rem;align-items:start; }
 [data-builder-block][data-layout="section-form-handling-preface"] .contact-shell > div:first-child { grid-column:1/5;grid-row:1; }
 [data-builder-block][data-layout="section-form-handling-preface"] .contact-form { display:contents; }
 [data-builder-block][data-layout="section-form-handling-preface"] .contact-form:has(> .contact-choice) { grid-column:1 / -1; }
 [data-builder-block][data-layout="section-form-handling-preface"] .contact-form > .small-note { grid-column:5/7;grid-row:1;padding:1rem;border:1px solid currentColor; }
 [data-builder-block][data-layout="section-form-handling-preface"] label:has(input[name="name"]) { grid-column:1/3;grid-row:2; }
 [data-builder-block][data-layout="section-form-handling-preface"] label:has(input[name="email"]) { grid-column:3/5;grid-row:2; }
 [data-builder-block][data-layout="section-form-handling-preface"] label:has(input[name="phone"]) { grid-column:5/7;grid-row:2; }
 [data-builder-block][data-layout="section-form-handling-preface"] label:has(textarea[name="message"]) { grid-column:1/-1;grid-row:3; }
 [data-builder-block][data-layout="section-form-handling-preface"] .contact-form > button { grid-column:5/7;grid-row:4;justify-self:end; }
 [data-builder-block][data-layout="section-form-handling-preface"] .contact-shell:not(:has(input[name="phone"])) label:has(input[name="name"]) { grid-column:1/4; }
 [data-builder-block][data-layout="section-form-handling-preface"] .contact-shell:not(:has(input[name="phone"])) label:has(input[name="email"]) { grid-column:4/7; }
}
CSS;
 }
}
