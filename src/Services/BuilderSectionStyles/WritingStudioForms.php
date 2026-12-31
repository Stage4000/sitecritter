<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Layouts for the same native contact form. No visitor script or additional field names. */
final class WritingStudioForms
{
    /** Small, local line drawings. The form's heading conveys its purpose. */
    public static function illustration(mixed $layout): string
    {
        $drawing = match ($layout) {
            'section-form-contact-studio' => <<<'SVG'
                <circle cx="48" cy="42" r="38" fill="var(--accent)" stroke="none"/>
                <g stroke="var(--accent-text)" stroke-width="2.6"><path d="M29 24h30a6 6 0 0 1 6 6v15a6 6 0 0 1-6 6H45L33 60v-9h-4a6 6 0 0 1-6-6V30a6 6 0 0 1 6-6Z"/>
                <path d="M73 37v14a7 7 0 0 1-7 7h-1v8l-11-8h-6M33 34h21m-21 8h13"/></g>
                <path d="M85 14l6-7m0 15 9-1m-22-12 1-7"/>
                SVG,
            'section-form-contact-ticket' => <<<'SVG'
                <g transform="rotate(-11 56 42)"><rect x="17" y="14" width="76" height="56" rx="10"/>
                <path d="M17 26h76M17 58h76M34 14v12m44-12v12M34 58v12m44-12v12"/>
                <path d="M55 29q1 12 13 13-12 1-13 13-1-12-13-13 12-1 13-13Z" fill="currentColor"/>
                <circle cx="30" cy="42" r="2.4"/><circle cx="80" cy="42" r="2.4"/></g>
                SVG,
            'section-form-contact-letter' => <<<'SVG'
                <g transform="rotate(9 74 40)"><rect x="41" y="7" width="60" height="70" rx="3" stroke-dasharray="2 4"/>
                <rect x="47" y="13" width="48" height="58" rx="2"/><circle cx="71" cy="42" r="19" stroke-width="1.3"/>
                <path d="M58 34h26v16H58z M58 34l13 10 13-10M58 50l8-8m10 0 8 8"/></g>
                <path d="M3 43q10-5 20 0t20 0M3 51q10-5 20 0t20 0M3 59q10-5 20 0t20 0"/>
                SVG,
            default => '',
        };
        if ($drawing === '') return '';
        return '<svg class="contact-emblem" aria-hidden="true" viewBox="0 0 110 86" width="110" height="86" fill="none"'
            . ' stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="2">' . $drawing . '</svg>';
    }

    public static function css(): string
    {
        return <<<'CSS'
        [data-layout^="section-form-contact-"] .shell { container: contact / inline-size; padding-inline: min(1.25rem,5vw); }
        [data-builder-block][data-layout^="section-form-contact-"] .contact-shell.row {
            --pad: clamp(min(1rem, 4.5vw), 3.4vw, 2.6rem);
            --edge: color-mix(in srgb, var(--accent) 13%, #d6dbe2);
            --sheet: #fff;
            --pen: #18202c;
            --pencil: #505967;
            --rule: #818994;
            display: grid; grid-template-columns: minmax(0,1fr); gap: 0; margin: 0 auto;
            border-radius: 1.45rem; overflow-wrap: anywhere; text-align: start;
        }
        [data-layout^="section-form-contact-"] .contact-shell.row > * { min-width: 0; margin: 0; padding: 0; }
        [data-layout^="section-form-contact-"] .contact-emblem { display: block; max-width: 100%; height: auto; }
        [data-layout^="section-form-contact-"] h2 {
            margin: 0; font-size: clamp(min(1.9rem, 10vw),4.1vw,3.5rem); line-height: 1.06; letter-spacing: -.042em;
            text-wrap: balance;
        }
        [data-layout^="section-form-contact-"] .content-copy { margin-block: 1rem 0; max-width: 48ch; font-size: 1.08rem; line-height: 1.55; }
        [data-layout^="section-form-contact-"] .content-copy:empty { display: none; }
        [data-layout^="section-form-contact-"] .small-note { margin: .75rem 0 0; line-height: 1.5; overflow-wrap: anywhere; }
        [data-layout^="section-form-contact-"] .contact-shell.row > .contact-form {
            display: grid; grid-template-columns: minmax(0,1fr); padding: var(--pad); gap: 1.1rem;
            color-scheme: light; color: var(--pen); background: var(--sheet); border-radius: 1.4rem;
            box-shadow: none; --muted: var(--pencil);
        }
        [data-layout^="section-form-contact-"] .contact-form > * { min-width: 0; max-width: 100%; }
        [data-layout^="section-form-contact-"] .contact-form label { display: grid; grid-template-columns: minmax(0,1fr); align-content: start; gap: .46rem; margin: 0; color: inherit; }
        [data-layout^="section-form-contact-"] .contact-form label > span { font-weight: 650; line-height: 1.35; font-size: .92rem; }
        [data-layout^="section-form-contact-"] .contact-form :is(input, textarea) {
            border: 1px solid var(--rule); border-radius: .65rem; padding: .8rem .95rem;
            font: inherit; font-size: 1rem; line-height: 1.45; color: var(--pen); background: var(--sheet);
            min-height: 46px; margin: 0; width: 100%;
        }
        [data-layout^="section-form-contact-"] .contact-form textarea { min-height: 7rem; resize: vertical; }
        [data-layout^="section-form-contact-"] .contact-form :is(input,textarea,button):focus-visible { outline: 3px solid var(--pen); outline-offset: 3px; }
        [data-layout^="section-form-contact-"] .contact-form :is(small,.small-note) { color: var(--pencil); font-size: .86rem; line-height: 1.48; margin: 0; }
        [data-layout^="section-form-contact-"] .contact-form button {
            display: flex; align-items: center; justify-content: center; gap: 1.2rem;
            min-height: 50px; font: inherit; line-height: 1.35; font-weight: 700; border: 1px solid var(--pen);
            background: var(--accent); color: var(--accent-text); padding: .85rem min(1.35rem,5vw);
            border-radius: 2rem; overflow-wrap: anywhere;
        }
        [data-layout^="section-form-contact-"] .contact-form button:disabled { opacity: 1; }
        [data-layout^="section-form-contact-"] .contact-form button:enabled:hover { text-decoration: underline; text-underline-offset: .2em; }
        [data-layout^="section-form-contact-"] .contact-form button::after {
            content: ""; flex: none; width: 1.05em; height: .86em; background: currentColor;
            clip-path: polygon(0 44%,78% 44%,48% 10%,57% 0,100% 50%,57% 100%,48% 90%,78% 56%,0 56%);
        }

        /* Studio pairs a short personal introduction with a self-contained enquiry card. */
        [data-builder-block][data-layout="section-form-contact-studio"] .contact-shell.row { gap: var(--pad); align-items: center; }
        [data-layout="section-form-contact-studio"] .contact-emblem { width: 6.4rem; margin: 0 0 1.6rem -.38rem; }
        [data-layout="section-form-contact-studio"] .contact-shell.row > .contact-form {
            border: 1px solid var(--edge); box-shadow: 0 1.2rem 2.8rem -1.3rem #0b143333;
        }
        [data-layout="section-form-contact-studio"] .contact-form :is(input, textarea) { background: #f8f9fc; }
        [data-layout="section-form-contact-studio"] .contact-form button { justify-content: space-between; border-radius: .75rem; }

        /* Ticket uses an accent band, a perforated edge and two writing areas. */
        [data-layout="section-form-contact-ticket"] .contact-shell { border: 1px solid var(--edge); background: var(--sheet); }
        [data-layout="section-form-contact-ticket"] .contact-shell.row > :first-child {
            display: grid; position: relative; padding: var(--pad); gap: 1rem; align-items: center;
            background: var(--accent); border-radius: 1.35rem 1.35rem 0 0;
            color: var(--accent-text); --builder-ink: var(--accent-text); --muted: var(--accent-text);
        }
        [data-layout="section-form-contact-ticket"] .contact-emblem { width: 5rem; }
        [data-layout="section-form-contact-ticket"] .content-copy { margin: 0; }
        [data-layout="section-form-contact-ticket"] .contact-shell.row > :first-child::after {
            content: ""; position: absolute; inset: auto .8rem -1px; height: .58rem;
            background: radial-gradient(ellipse at 50% 100%, var(--sheet) 45%, transparent 49%) center/1.35rem 100% repeat-x;
        }
        [data-layout="section-form-contact-ticket"] .contact-form .small-note { align-self: center; }

        /* Letter keeps a narrow measure and one reading path with ruled writing lines. */
        [data-builder-block][data-layout="section-form-contact-letter"] .contact-shell.row {
            --sheet: #fffdf7; max-width: 50rem; background: var(--sheet); border: 1px solid var(--edge);
            border-radius: .25rem; border-top: .45rem solid var(--accent); box-shadow: .32rem .32rem 0 var(--edge);
            --builder-ink: var(--pen); --muted: var(--pencil); color: var(--pen);
        }
        [data-layout="section-form-contact-letter"] .contact-shell.row > :first-child { padding: var(--pad) var(--pad) 0; }
        [data-layout="section-form-contact-letter"] .contact-emblem { width: 7rem; color: var(--accent); margin-bottom: .8rem; }
        [data-layout="section-form-contact-letter"] .contact-form :is(input,textarea) {
            padding-inline: .25rem; border: none; border-radius: 0; border-bottom: 1px solid var(--rule);
        }
        [data-layout="section-form-contact-letter"] .contact-form textarea {
            line-height: 1.85rem; padding-block: .15rem 0; background: repeating-linear-gradient(transparent 0 calc(1.85rem - 1px),var(--edge) calc(1.85rem - 1px) 1.85rem);
        }
        [data-layout="section-form-contact-letter"] .contact-form button { justify-self: end; }
        @container contact (max-width: 17rem) {
            [data-layout^="section-form-contact-"] .contact-form button::after { display: none; }
        }
        @container contact (min-width: 35rem) {
            [data-layout="section-form-contact-letter"] .contact-emblem { float: right; margin: 0 0 1rem 2rem; }
            [data-layout="section-form-contact-letter"] .contact-form label {
                grid-template-columns: minmax(0,1fr) minmax(0,3fr); column-gap: 1rem; align-items: baseline;
            }
            [data-layout="section-form-contact-letter"] .contact-form small { grid-column: 2; }
            [data-layout="section-form-contact-ticket"] .contact-shell.row > :first-child { grid-template-columns: auto minmax(0,1fr); column-gap: 1.5rem; }
            [data-layout="section-form-contact-ticket"] .contact-emblem { grid-row: 1 / span 2; }
            [data-layout="section-form-contact-ticket"] :is(.small-note, .content-copy) { grid-column: 2; }
            [data-layout="section-form-contact-ticket"] .contact-form > .small-note { grid-column: auto; }
        }
        @container contact (min-width: 46rem) {
            [data-builder-block][data-layout="section-form-contact-studio"] .contact-shell.row { grid-template-columns: minmax(0,5fr) minmax(0,7fr); gap: clamp(2rem,6vw,6rem); }
            [data-layout="section-form-contact-studio"] .contact-shell.row > .contact-form { grid-template-columns: repeat(2,minmax(0,1fr)); }
            [data-layout="section-form-contact-studio"] .contact-form > :is(label:has(textarea,input[type="tel"]),.small-note,button) { grid-column: 1 / -1; }
            [data-layout="section-form-contact-ticket"] .contact-shell.row > .contact-form { grid-template-columns: repeat(12,minmax(0,1fr)); column-gap: 1.5rem; }
            [data-layout="section-form-contact-ticket"] .contact-form > label { grid-column: 1 / span 5; }
            [data-layout="section-form-contact-ticket"] .contact-form > label:has(textarea) {
                grid-column: 6 / -1; grid-row: 1 / span 2; grid-template-rows: auto minmax(0,1fr) auto; align-content: stretch;
            }
            [data-layout="section-form-contact-ticket"] .contact-form:has(input[type="tel"]) label:has(textarea) { grid-row-end: span 3; }
            [data-layout="section-form-contact-ticket"] .contact-form textarea { height: 100%; }
            [data-layout="section-form-contact-ticket"] .contact-shell.row > .contact-form > .small-note { grid-column: 1 / span 8; }
            [data-layout="section-form-contact-ticket"] .contact-form button { grid-column: 9 / -1; justify-self: end; }
        }
        [data-builder-block][data-layout="section-form-contact-letter"] h2{font-family:var(--sc-text-heading-family,Georgia,serif);font-weight:400;letter-spacing:-.04em;line-height:1.08;text-wrap:balance;font-size:var(--sc-text-heading-size,clamp(1.4rem,1.1rem + 2.6cqi,3.8rem))}
        CSS;
    }
}
