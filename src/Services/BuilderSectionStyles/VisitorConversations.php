<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

final class VisitorConversations
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-faq[data-layout="section-faq-group-order-reading-room"] > .shell { container-type:inline-size; container-name:vc-reading; }
.builder-faq[data-layout="section-faq-group-order-reading-room"] .builder-faq-entries { display:flow-root; min-width:0; padding:0; margin:1.75rem 0 0; }
.builder-faq[data-layout="section-faq-group-order-reading-room"] .builder-faq-entries > details { display:flow-root; width:auto; max-width:100%; min-width:0; margin:0; padding:0; border:0; border-block-end:1px solid currentColor; border-radius:0; overflow:visible; }
.builder-faq[data-layout="section-faq-group-order-reading-room"] summary { min-height:44px; padding:1rem .25rem; line-height:1.6; list-style-position:inside; overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-group-order-reading-room"] .content-copy { margin:0; padding:.5rem .25rem 1.5rem; max-width:none; line-height:1.8; overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-group-order-reading-room"] summary:focus-visible { outline:3px solid var(--builder-ink,currentColor); outline-offset:4px; }
@container vc-reading (min-width:56em) {
    .builder-faq[data-layout="section-faq-group-order-reading-room"] .builder-faq-entries:has(> details[open]):has(> details:not([open])) > details[open] { float:right; clear:right; width:66%; margin:0 0 1.5rem; border-block-start:2px solid currentColor; }
    .builder-faq[data-layout="section-faq-group-order-reading-room"] .builder-faq-entries:has(> details[open]):has(> details:not([open])) > details:not([open]) { width:calc(34% - 2rem); margin:0 0 .75rem; }
}

[data-builder-block]:is([data-layout="section-form-property-enquiry-workbench"],[data-layout="section-form-delivery-brief-desk"]) > .shell { container-type:inline-size; container-name:vc-contact; }
[data-builder-block]:is([data-layout="section-form-property-enquiry-workbench"],[data-layout="section-form-delivery-brief-desk"]) .contact-shell { display:grid; grid-template-columns:minmax(0,1fr); gap:1.5rem; min-width:0; max-width:none; margin:0; }
[data-builder-block]:is([data-layout="section-form-property-enquiry-workbench"],[data-layout="section-form-delivery-brief-desk"]) .contact-shell > div:first-child { min-width:0; max-width:72ch; }
[data-builder-block]:is([data-layout="section-form-property-enquiry-workbench"],[data-layout="section-form-delivery-brief-desk"]) .contact-shell > div:first-child > .content-copy { line-height:1.7; overflow-wrap:anywhere; }
[data-builder-block]:is([data-layout="section-form-property-enquiry-workbench"],[data-layout="section-form-delivery-brief-desk"]) .contact-form { display:grid; grid-template-columns:minmax(0,1fr); gap:1.25rem; min-width:0; max-width:100%; margin:0; padding:0; background:transparent; border-radius:0; box-shadow:none; }
[data-builder-block]:is([data-layout="section-form-property-enquiry-workbench"],[data-layout="section-form-delivery-brief-desk"]) .contact-form label { display:grid; align-content:start; gap:.5rem; min-width:0; max-width:100%; width:auto; margin:0; padding:0; font-size:1em; color:var(--builder-ink); }
[data-builder-block]:is([data-layout="section-form-property-enquiry-workbench"],[data-layout="section-form-delivery-brief-desk"]) .contact-form label :is(input,textarea) { box-sizing:border-box; min-width:0; max-width:100%; width:100%; min-height:44px; font:inherit; color:var(--muted); }
[data-builder-block]:is([data-layout="section-form-property-enquiry-workbench"],[data-layout="section-form-delivery-brief-desk"]) .contact-form label textarea { min-height:12em; resize:vertical; }
[data-builder-block]:is([data-layout="section-form-property-enquiry-workbench"],[data-layout="section-form-delivery-brief-desk"]) .contact-form > .small-note { min-width:0; max-width:100%; margin:0; padding:0; font-size:1em; line-height:1.7; color:var(--builder-ink); overflow-wrap:anywhere; }
[data-builder-block]:is([data-layout="section-form-property-enquiry-workbench"],[data-layout="section-form-delivery-brief-desk"]) .contact-form > button { min-height:44px; min-width:0; max-width:100%; width:fit-content; margin:0; font:inherit; font-weight:700; white-space:normal; overflow-wrap:anywhere; }

@container vc-contact (min-width:56em) {
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] .contact-shell { grid-template-columns:minmax(0,3fr) minmax(0,3fr) minmax(0,6fr); gap:1.25rem 2rem; --vc-field-end:4; }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] .contact-shell:not(:has(input[name="phone"])) { --vc-field-end:3; }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] .contact-shell > div:first-child { grid-column:1; grid-row:1 / var(--vc-field-end); }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] .contact-form { display:contents; }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] .contact-form:has(> .contact-choice) { grid-column:2 / -1; }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] label:has(input[name="name"]) { grid-column:2; grid-row:1; }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] label:has(input[name="email"]) { grid-column:2; grid-row:2; }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] label:has(input[name="phone"]) { grid-column:2; grid-row:3; }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] label:has(textarea[name="message"]) { grid-column:3; grid-row:1 / var(--vc-field-end); display:grid; grid-template-rows:auto minmax(12em,1fr); }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] textarea[name="message"] { height:100%; }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] .contact-form > .small-note { grid-column:2 / -1; grid-row:var(--vc-field-end); }
    [data-builder-block][data-layout="section-form-property-enquiry-workbench"] .contact-form > button { grid-column:3; grid-row:calc(var(--vc-field-end) + 1); justify-self:end; }

    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-shell { grid-template-columns:repeat(3,minmax(0,1fr)); gap:1.5rem 2rem; --vc-contact-row:2; --vc-writing-row:3; --vc-footer-row:4; }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-shell:has(> div:first-child > .small-note) { --vc-contact-row:4; --vc-writing-row:5; --vc-footer-row:6; }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-shell > div:first-child,
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-form { display:contents; }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-form:has(> .contact-choice) { grid-column:2 / -1; grid-row:var(--vc-contact-row); }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-shell:has(.contact-choice) > div:first-child > .content-copy { grid-row:var(--vc-contact-row); }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-shell > div:first-child > h2 { grid-column:1 / -1; grid-row:1; margin:0; }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-shell > div:first-child > .content-copy { grid-column:1; grid-row:var(--vc-writing-row); padding-block-start:1rem; border-block-start:2px solid currentColor; }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-shell > div:first-child > .small-note:nth-last-child(2) { grid-column:1 / -1; grid-row:2; margin:0; }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-shell > div:first-child > .small-note:last-child { grid-column:1 / -1; grid-row:3; margin:0; }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] label:has(input[name="name"]) { grid-column:1; grid-row:var(--vc-contact-row); }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] label:has(input[name="email"]) { grid-column:2; grid-row:var(--vc-contact-row); }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] label:has(input[name="phone"]) { grid-column:3; grid-row:var(--vc-contact-row); }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-form:not(:has(input[name="phone"])) label:has(input[name="email"]) { grid-column:2 / -1; }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] label:has(textarea[name="message"]) { grid-column:2 / -1; grid-row:var(--vc-writing-row); }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-form > .small-note { grid-column:1 / 3; grid-row:var(--vc-footer-row); }
    [data-builder-block][data-layout="section-form-delivery-brief-desk"] .contact-form > button { grid-column:3; grid-row:var(--vc-footer-row); align-self:end; justify-self:end; }
}
CSS;
    }
}
