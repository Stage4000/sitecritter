<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\HtmlText;

final class BuilderFormChoice
{
    public static function render(FormChoiceQuestion $question, bool $preview): string
    {
        $version = $preview ? '' : '<input type="hidden" name="choice_version" value="' . $question->version() . '">';
        $rules = ($question->required ? ' required' : '') . ($preview ? ' disabled' : '');
        $label = HtmlText::escape($question->label);
        $instruction = $question->required ? 'Choose one' : 'Optional';
        $options = '';
        foreach ($question->options as $index => $text) {
            $options .= self::option((string) $index, $text, $rules);
        }
        if (!$question->required) {
            $options .= self::option('', FormChoiceQuestion::SKIP, $rules);
        }

        return <<<HTML
        {$version}
        <fieldset class="contact-choice">
            <legend>{$label} <span>{$instruction}</span></legend>
            <div>{$options}</div>
        </fieldset>
        HTML;
    }

    private static function option(string $value, string $text, string $rules): string
    {
        return '<label><input type="radio" name="choice_answer" value="' . $value . '"' . $rules . '>'
            . '<span dir="auto">' . HtmlText::escape($text) . '</span></label>';
    }

    /** Some authored layouts position the original fields on fixed grid lines.
     * A question needs room to wrap and must follow the same order as the keyboard. */
    public static function styles(): string
    {
        return <<<'CSS'

        #contact .contact-form:has(> .contact-choice) {
            display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); grid-template-rows:none;
            grid-template-areas:none; gap:1.1rem; align-content:start; container:contact-fields / inline-size;
        }
        #contact .contact-form:has(> .contact-choice) > :is(label,fieldset,.small-note,button) {
            grid-column:1/-1; grid-row:auto; order:0; min-width:0; max-width:100%;
        }
        #contact .contact-form:has(> .contact-choice) > label {
            display:grid; grid-template-columns:minmax(0,1fr); grid-template-rows:auto;
            align-content:start; gap:.45rem;
        }
        #contact .contact-form:has(> .contact-choice) > label > :is(span,input,textarea,small) {
            grid-area:auto; min-width:0; max-width:100%; overflow-wrap:anywhere;
        }
        #contact .contact-form:has(> .contact-choice) > .small-note { margin:0; align-self:center; }
        @container contact-fields (min-width:32rem) {
            #contact .contact-form:has(> .contact-choice) > label:has(> input[name="name"]) { grid-column:1; }
            #contact .contact-form:has(> .contact-choice) > label:has(> input[name="email"]) { grid-column:2; }
        }
        #contact .contact-choice {
            box-sizing:border-box; margin:0; padding:clamp(.75rem,2cqi,1.2rem);
            background:#f2f5f7; color:#172c3a; border:1px solid #dae2e8; border-radius:.9rem; font:inherit;
        }
        #contact .contact-choice legend {
            float:inline-start; width:100%; padding:0; margin:0 0 .65rem; font:inherit; font-weight:650;
            line-height:1.45; color:inherit; overflow-wrap:anywhere;
        }
        #contact .contact-choice legend span { font-weight:450; font-size:.87em; color:#42556a; margin-inline-start:.35em; }
        #contact .contact-choice > div {
            clear:both; display:flex; flex-wrap:wrap; gap:.65rem;
        }
        #contact .contact-choice label {
            display:flex; flex:1 1 12rem; align-items:center; gap:.65rem; margin:0; min-width:0; min-height:48px;
            padding:.65rem .8rem; border:1px solid #8796a6; border-radius:.65rem; cursor:pointer;
            background:#fff; color:#182b3a; text-align:start; font:inherit; line-height:1.4;
        }
        #contact .contact-choice label span {
            min-width:0; overflow-wrap:anywhere; white-space:normal; font:inherit; color:inherit; padding:0;
        }
        #contact .contact-choice label:has(:checked) {
            border-color:currentColor; font-weight:650;
            background:color-mix(in srgb,var(--accent) 10%,white);
        }
        #contact .contact-choice label:hover { border-color:currentColor; }
        #contact .contact-choice label:has(:focus-visible) { outline:3px solid #17599c; outline-offset:2px; }
        #contact .contact-choice label:has(:focus-visible) input[type="radio"] { outline:none; }
        #contact .contact-choice input[type="radio"] {
            all:revert; margin:0; flex:none; width:1.15rem; height:1.15rem; accent-color:#1d394e; cursor:inherit;
        }
        /* At large text sizes keep the full label usable, even inside a narrow form. */
        @container contact-fields (max-width:12rem) {
            #contact .contact-choice { padding-inline: 6px; }
            #contact .contact-choice label { flex-direction:column; align-items:flex-start; gap:.35rem; padding-inline:8px; }
            #contact .contact-choice label span { max-width:100%; }
        }
        @container contact-fields (min-width:38rem) {
            #contact .contact-form:has(> .contact-choice) > .small-note { grid-column:1; }
            #contact .contact-form:has(> .contact-choice) > button[type] { grid-column:2; justify-self:end; }
        }
        @media (forced-colors:active) {
            #contact .contact-choice label:has(:checked) { border-color:Highlight; }
        }

        CSS;
    }
}
