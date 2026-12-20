<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

final class VisitorSupportNotes
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-pricing-shared-brief-rail"],[data-layout="section-faq-sticky-question-notes"],[data-layout="section-form-optional-reply-desk"]) { container-type:inline-size; container-name:vsn-reading; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] > .shell > .content-copy { line-height:1.8; overflow-wrap:anywhere; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-pricing-list { display:grid; grid-template-columns:minmax(0,1fr); gap:2rem; min-width:0; padding:0; margin:2rem 0 0; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-price-card { display:grid; grid-template-columns:minmax(0,1fr); gap:.8rem; min-width:0; max-width:100%; width:auto; margin:0; padding:1.5rem 0; border:0; border-block-start:1px solid currentColor; border-radius:0; overflow-wrap:anywhere; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-price-card > * { min-width:0; max-width:100%; margin:0; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-price-card h3 { font-size:1.4em; line-height:1.4; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-price-value { font-size:1.2em; line-height:1.5; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-price-badge { border:0; padding:0; font-size:.95em; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-price-card .content-copy { line-height:1.8; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-price-features { line-height:1.7; padding-inline-start:1.25rem; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-price-action { width:fit-content; max-width:100%; min-height:44px; margin-top:.5rem; font:inherit; font-weight:700; white-space:normal; }
.builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-price-card--featured { border-block-start-width:3px; }

.builder-faq[data-layout="section-faq-sticky-question-notes"] .builder-faq-entries { display:block; min-width:0; margin:1.75rem 0 0; padding:0; }
.builder-faq[data-layout="section-faq-sticky-question-notes"] .builder-faq-entries > details { display:flow-root; min-width:0; width:auto; max-width:100%; margin:0; padding:0; border:0; border-block-end:1px solid currentColor; border-radius:0; overflow:visible; }
.builder-faq[data-layout="section-faq-sticky-question-notes"] summary { min-height:44px; padding:1rem .25rem; line-height:1.6; list-style-position:inside; overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-sticky-question-notes"] .content-copy { margin:0; max-width:none; padding:.5rem .25rem 1.5rem; line-height:1.8; overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-sticky-question-notes"] summary:focus-visible { outline:3px solid var(--builder-ink,currentColor); outline-offset:4px; }
.builder-faq[data-layout="section-faq-sticky-question-notes"] > .shell,
.builder-faq[data-layout="section-faq-sticky-question-notes"] .builder-faq-entries,
.builder-faq[data-layout="section-faq-sticky-question-notes"] details,
.builder-faq[data-layout="section-faq-sticky-question-notes"] summary { background:inherit; }
.builder-faq[data-layout="section-faq-sticky-question-notes"] details { isolation:isolate; }
.builder-faq[data-layout="section-faq-sticky-question-notes"] { --vsn-question-surface:#fff; }
.builder-faq[data-layout="section-faq-sticky-question-notes"][data-tone="tint"] { --vsn-question-surface:#edf5fa; }
.builder-faq[data-layout="section-faq-sticky-question-notes"][data-tone="dark"] { --vsn-question-surface:#152a36; }
.builder-faq[data-layout="section-faq-sticky-question-notes"] summary { background:var(--vsn-question-surface); }

[data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-shell { display:grid; grid-template-columns:minmax(0,1fr); gap:1.5rem; min-width:0; max-width:none; margin:0; }
[data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-shell > div:first-child { min-width:0; max-width:72ch; padding:0; }
[data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-shell > div:first-child > .content-copy { line-height:1.7; overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form { display:grid; grid-template-columns:minmax(0,1fr); gap:1.25rem; min-width:0; max-width:100%; margin:0; padding:0; background:transparent; box-shadow:none; }
[data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form label { display:grid; align-content:start; gap:.5rem; min-width:0; width:auto; max-width:100%; margin:0; padding:0; font-size:1em; color:var(--builder-ink); }
[data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form label :is(input,textarea) { min-width:0; width:100%; max-width:100%; min-height:44px; box-sizing:border-box; font:inherit; color:var(--muted); }
[data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form label textarea { min-height:12em; resize:vertical; }
[data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form > .small-note { margin:0; min-width:0; max-width:100%; padding:0; font-size:1em; line-height:1.7; color:var(--builder-ink); overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form > button { width:fit-content; min-height:44px; max-width:100%; margin:0; font:inherit; font-weight:700; white-space:normal; }

@container vsn-reading (min-width:56em) {
    .builder-pricing[data-layout="section-pricing-shared-brief-rail"] > .shell { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,3fr); grid-template-rows:max-content minmax(0,1fr); gap:1.5rem 2.5rem; align-items:start; }
    .builder-pricing[data-layout="section-pricing-shared-brief-rail"] > .shell > h2 { grid-column:1; grid-row:1; margin:0; }
    .builder-pricing[data-layout="section-pricing-shared-brief-rail"] > .shell > .content-copy { grid-column:1; grid-row:2; }
    .builder-pricing[data-layout="section-pricing-shared-brief-rail"] .builder-pricing-list { grid-column:2; grid-row:1 / 3; margin:0; }
    [data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form { grid-template-columns:minmax(0,1fr) minmax(0,2fr); gap:1.25rem 2rem; }
    [data-builder-block][data-layout="section-form-optional-reply-desk"] label:has(input[name="name"]) { grid-column:1; grid-row:1; }
    [data-builder-block][data-layout="section-form-optional-reply-desk"] label:has(input[name="email"]) { grid-column:2; grid-row:1; }
    [data-builder-block][data-layout="section-form-optional-reply-desk"] label:has(input[name="phone"]) { grid-column:1; grid-row:2; }
    [data-builder-block][data-layout="section-form-optional-reply-desk"] label:has(textarea[name="message"]) { grid-column:2; grid-row:2 / 4; display:grid; grid-template-rows:auto minmax(12em,1fr); }
    [data-builder-block][data-layout="section-form-optional-reply-desk"] textarea[name="message"] { height:100%; }
    [data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form > .small-note { grid-column:1; grid-row:3; }
    [data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form:not(:has(input[name="phone"])) label:has(textarea) { grid-column:1 / -1; grid-row:2; }
    [data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form:not(:has(input[name="phone"])) > .small-note { grid-column:1 / -1; grid-row:3; align-self:start; }
    [data-builder-block][data-layout="section-form-optional-reply-desk"] .contact-form > button { grid-column:2; grid-row:4; justify-self:end; }
}
@media (prefers-reduced-motion:no-preference) {
@container vsn-reading (min-width:56em) {
    .builder-faq[data-layout="section-faq-sticky-question-notes"] summary { position:sticky; inset-block-start:1rem; z-index:1; border-block-end:1px solid currentColor; }
}
}
CSS;
    }
}
