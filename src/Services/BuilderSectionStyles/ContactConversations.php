<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Existing native contact fields, submission semantics, notices and honeypot stay intact. */
final class ContactConversations
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block][data-layout="section-form-message-workspace"] .contact-shell,
[data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-shell,
[data-builder-block][data-layout="section-form-reply-rail"] .contact-shell {
    display:grid; grid-template-columns:minmax(0,1fr); gap:1.5rem;
    max-width:none; margin-inline:0; min-width:0;
}
[data-builder-block][data-layout="section-form-message-workspace"] .contact-shell > div:first-child,
[data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-shell > div:first-child,
[data-builder-block][data-layout="section-form-reply-rail"] .contact-shell > div:first-child { max-width:70ch; min-width:0; }
[data-builder-block][data-layout="section-form-message-workspace"] .contact-form,
[data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form,
[data-builder-block][data-layout="section-form-reply-rail"] .contact-form {
    display:grid; grid-template-columns:minmax(0,1fr); gap:1rem;
    min-width:0; max-width:100%; margin:0; padding:clamp(1rem,3vw,2rem); box-shadow:none;
}
[data-builder-block][data-layout="section-form-message-workspace"] .contact-form label,
[data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form label,
[data-builder-block][data-layout="section-form-reply-rail"] .contact-form label { min-width:0; width:auto; max-width:100%; margin:0; padding:0; }
[data-builder-block][data-layout="section-form-message-workspace"] .contact-form label :is(input,textarea),
[data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form label :is(input,textarea),
[data-builder-block][data-layout="section-form-reply-rail"] .contact-form label :is(input,textarea) {
    min-width:0; width:100%; max-width:100%; box-sizing:border-box; min-height:44px;
}
[data-builder-block][data-layout="section-form-message-workspace"] .contact-form textarea,
[data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form textarea,
[data-builder-block][data-layout="section-form-reply-rail"] .contact-form textarea { resize:vertical; }
[data-builder-block][data-layout="section-form-message-workspace"] .contact-form > .small-note,
[data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form > .small-note,
[data-builder-block][data-layout="section-form-reply-rail"] .contact-form > .small-note { margin:0; min-width:0; max-width:100%; line-height:1.6; }
[data-builder-block][data-layout="section-form-message-workspace"] .contact-form > button,
[data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form > button,
[data-builder-block][data-layout="section-form-reply-rail"] .contact-form > button { min-width:0; max-width:100%; min-height:44px; white-space:normal; overflow-wrap:anywhere; }

/* Identity fields form one rail; the message gets a larger adjacent workspace. */
@media (min-width:768px) {
    [data-builder-block][data-layout="section-form-message-workspace"] .contact-form { grid-template-columns:minmax(12rem,1fr) minmax(0,2fr); }
    [data-builder-block][data-layout="section-form-message-workspace"] label:has(input[name="name"]) { grid-column:1; grid-row:1; }
    [data-builder-block][data-layout="section-form-message-workspace"] label:has(input[name="email"]) { grid-column:1; grid-row:2; }
    [data-builder-block][data-layout="section-form-message-workspace"] label:has(input[name="phone"]) { grid-column:1; grid-row:3; }
    [data-builder-block][data-layout="section-form-message-workspace"] label:has(textarea[name="message"]) {
        grid-column:2; grid-row:1 / 4; display:grid; grid-template-rows:auto minmax(12rem,1fr);
    }
    [data-builder-block][data-layout="section-form-message-workspace"] textarea[name="message"] { height:100%; }
    [data-builder-block][data-layout="section-form-message-workspace"] .contact-form > .small-note { grid-column:1 / -1; grid-row:4; }
    [data-builder-block][data-layout="section-form-message-workspace"] .contact-form > button { grid-column:2; grid-row:5; justify-self:end; }
    [data-builder-block][data-layout="section-form-message-workspace"] .contact-form:not(:has(input[name="phone"])) label:has(textarea) { grid-row:1 / 3; }
    [data-builder-block][data-layout="section-form-message-workspace"] .contact-form:not(:has(input[name="phone"])) > .small-note { grid-row:3; }
    [data-builder-block][data-layout="section-form-message-workspace"] .contact-form:not(:has(input[name="phone"])) > button { grid-row:4; }
}

/* A labeled record: every native field gets a readable horizontal row. */
[data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form { border-block:1px solid currentColor; border-radius:0; }
[data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form :is(input,textarea) { border-radius:.2rem; }
@media (min-width:768px) {
    [data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form label { grid-template-columns:minmax(7rem,1fr) minmax(0,3fr); gap:1rem; align-items:start; }
    [data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form label > span { padding-block-start:.85rem; }
    [data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form textarea { min-height:12rem; }
    [data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form > .small-note { max-width:calc(75% - .75rem); justify-self:end; }
    [data-builder-block][data-layout="section-form-enquiry-ledger"] .contact-form > button { justify-self:end; }
}

/* Contact details precede a message panel and its privacy-and-send rail. */
@media (min-width:768px) {
    [data-builder-block][data-layout="section-form-reply-rail"] .contact-form { grid-template-columns:repeat(3,minmax(0,1fr)); }
    [data-builder-block][data-layout="section-form-reply-rail"] label:has(input[name="name"]) { grid-column:1; grid-row:1; }
    [data-builder-block][data-layout="section-form-reply-rail"] label:has(input[name="email"]) { grid-column:2; grid-row:1; }
    [data-builder-block][data-layout="section-form-reply-rail"] label:has(input[name="phone"]) { grid-column:3; grid-row:1; }
    [data-builder-block][data-layout="section-form-reply-rail"] label:has(textarea[name="message"]) { grid-column:1 / 3; grid-row:2 / 4; display:grid; grid-template-rows:auto minmax(12rem,1fr); }
    [data-builder-block][data-layout="section-form-reply-rail"] textarea[name="message"] { height:100%; }
    [data-builder-block][data-layout="section-form-reply-rail"] .contact-form > .small-note { grid-column:3; grid-row:2; border-block-start:1px solid currentColor; padding-block-start:1rem; }
    [data-builder-block][data-layout="section-form-reply-rail"] .contact-form > button { grid-column:3; grid-row:3; align-self:end; }
    [data-builder-block][data-layout="section-form-reply-rail"] .contact-form:not(:has(input[name="phone"])) label:has(input[name="email"]) { grid-column:2 / -1; }
}
CSS;
    }
}
