<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Native galleries and contact controls; no media resolver or submission behavior. */
final class MediaAndContactExpansion
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block][data-layout="section-gallery-connected-essay"] > .shell { container-type:inline-size; container-name:mc-essay; }
[data-builder-block][data-layout="section-gallery-connected-essay"] h2 { max-width:40ch; overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-gallery-connected-essay"] .gallery-grid { position:relative; display:grid; grid-template-columns:minmax(0,1fr); gap:1.5rem; min-width:0; padding:0; margin:2rem 0 0; }
[data-builder-block][data-layout="section-gallery-connected-essay"] .gallery-card { position:relative; min-width:0; width:auto; max-width:100%; margin:0; padding:0; }
[data-builder-block][data-layout="section-gallery-connected-essay"] .gallery-card img { display:block; width:100%; max-width:100%; height:auto; aspect-ratio:auto; object-fit:contain; border-radius:0; }
@container mc-essay (min-width:44em) {
    [data-builder-block][data-layout="section-gallery-connected-essay"] .gallery-grid:has(> .gallery-card:nth-child(2)) { display:block; }
    [data-builder-block][data-layout="section-gallery-connected-essay"] .gallery-grid:has(> .gallery-card:nth-child(2))::before { content:""; position:absolute; inset-inline-start:50%; inset-block:0; border-inline-start:1px solid currentColor; pointer-events:none; }
    [data-builder-block][data-layout="section-gallery-connected-essay"] .gallery-grid:has(> .gallery-card:nth-child(2)) > .gallery-card { width:50%; padding-inline-end:2rem; box-sizing:border-box; margin-block-end:2rem; }
    [data-builder-block][data-layout="section-gallery-connected-essay"] .gallery-grid:has(> .gallery-card:nth-child(2)) > .gallery-card:nth-child(even) { margin-inline-start:auto; padding-inline-start:2rem; padding-inline-end:0; }
    [data-builder-block][data-layout="section-gallery-connected-essay"] .gallery-grid:has(> .gallery-card:nth-child(2)) > .gallery-card::after { content:""; position:absolute; inset-block-start:50%; inset-inline-end:0; width:2rem; border-block-start:1px solid currentColor; pointer-events:none; }
    [data-builder-block][data-layout="section-gallery-connected-essay"] .gallery-grid:has(> .gallery-card:nth-child(2)) > .gallery-card:nth-child(even)::after { inset-inline-start:0; inset-inline-end:auto; }
    [data-builder-block][data-layout="section-gallery-connected-essay"] .gallery-grid:has(> .gallery-card:nth-child(2)) > .gallery-card:last-child { margin-block-end:0; }
}

[data-builder-block][data-layout="section-form-letterhead-enquiry"] > .shell,
[data-builder-block][data-layout="section-form-handling-note-rail"] > .shell { container-type:inline-size; container-name:mc-contact; }
[data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-shell,
[data-builder-block][data-layout="section-form-handling-note-rail"] .contact-shell { display:grid; grid-template-columns:minmax(0,1fr); gap:1.5rem; min-width:0; max-width:none; margin:0; }
[data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-shell > div:first-child,
[data-builder-block][data-layout="section-form-handling-note-rail"] .contact-shell > div:first-child { min-width:0; max-width:72ch; }
[data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-form,
[data-builder-block][data-layout="section-form-handling-note-rail"] .contact-form { display:grid; grid-template-columns:minmax(0,1fr); gap:1.25rem; margin:0; min-width:0; max-width:100%; padding:0; background:transparent; box-shadow:none; border-radius:0; }
[data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-form label,
[data-builder-block][data-layout="section-form-handling-note-rail"] .contact-form label { display:grid; align-content:start; gap:.5rem; min-width:0; width:auto; max-width:100%; margin:0; padding:0; font-size:1em; color:var(--builder-ink); }
[data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-form label :is(input,textarea),
[data-builder-block][data-layout="section-form-handling-note-rail"] .contact-form label :is(input,textarea) { width:100%; min-width:0; max-width:100%; min-height:44px; box-sizing:border-box; font:inherit; color:var(--muted); }
[data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-form label textarea,
[data-builder-block][data-layout="section-form-handling-note-rail"] .contact-form label textarea { min-height:12em; resize:vertical; }
[data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-form > .small-note,
[data-builder-block][data-layout="section-form-handling-note-rail"] .contact-form > .small-note { min-width:0; max-width:100%; margin:0; padding:0; font-size:1em; line-height:1.7; color:var(--builder-ink); overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-form > button,
[data-builder-block][data-layout="section-form-handling-note-rail"] .contact-form > button { min-height:44px; min-width:0; max-width:100%; width:fit-content; margin:0; font:inherit; font-weight:700; white-space:normal; overflow-wrap:anywhere; }

@container mc-contact (min-width:44em) {
    [data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-shell { grid-template-columns:repeat(2,minmax(0,1fr)); gap:1.25rem 3rem; --mc-message-row:4; }
    [data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-shell:not(:has(input[name="phone"])) { --mc-message-row:3; }
    [data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-shell > div:first-child { grid-column:1; grid-row:1 / var(--mc-message-row); }
    [data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-form { display:contents; }
    [data-builder-block][data-layout="section-form-letterhead-enquiry"] label:has(input[name="name"]) { grid-column:2; grid-row:1; }
    [data-builder-block][data-layout="section-form-letterhead-enquiry"] label:has(input[name="email"]) { grid-column:2; grid-row:2; }
    [data-builder-block][data-layout="section-form-letterhead-enquiry"] label:has(input[name="phone"]) { grid-column:2; grid-row:3; }
    [data-builder-block][data-layout="section-form-letterhead-enquiry"] label:has(textarea[name="message"]) { grid-column:1 / -1; grid-row:var(--mc-message-row); border-block-start:1px solid currentColor; padding-block-start:1.25rem; }
    [data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-form > .small-note { grid-column:1; grid-row:calc(var(--mc-message-row) + 1); }
    [data-builder-block][data-layout="section-form-letterhead-enquiry"] .contact-form > button { grid-column:2; grid-row:calc(var(--mc-message-row) + 1); align-self:end; justify-self:end; }

    [data-builder-block][data-layout="section-form-handling-note-rail"] .contact-form { grid-template-columns:minmax(0,1fr) minmax(0,2fr); gap:1.25rem 2.5rem; --mc-action-row:5; }
    [data-builder-block][data-layout="section-form-handling-note-rail"] .contact-form:not(:has(input[name="phone"])) { --mc-action-row:4; }
    [data-builder-block][data-layout="section-form-handling-note-rail"] .contact-form > .small-note { grid-column:1; grid-row:1 / calc(var(--mc-action-row) + 1); align-self:stretch; padding:1rem 1.5rem 0 0; border-block-start:2px solid currentColor; border-inline-end:1px solid currentColor; }
    [data-builder-block][data-layout="section-form-handling-note-rail"] label:has(input[name="name"]) { grid-column:2; grid-row:1; }
    [data-builder-block][data-layout="section-form-handling-note-rail"] label:has(input[name="email"]) { grid-column:2; grid-row:2; }
    [data-builder-block][data-layout="section-form-handling-note-rail"] label:has(input[name="phone"]) { grid-column:2; grid-row:3; }
    [data-builder-block][data-layout="section-form-handling-note-rail"] label:has(textarea[name="message"]) { grid-column:2; grid-row:calc(var(--mc-action-row) - 1); }
    [data-builder-block][data-layout="section-form-handling-note-rail"] .contact-form > button { grid-column:2; grid-row:var(--mc-action-row); }
}
CSS;
    }
}
