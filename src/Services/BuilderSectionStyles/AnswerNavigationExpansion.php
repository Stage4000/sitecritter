<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Native independent disclosures; open state changes reading flow without scripts. */
final class AnswerNavigationExpansion
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-faq[data-layout="section-faq-question-ribbon"] > .shell { container-type:inline-size; container-name:an-reading; }
.builder-faq[data-layout="section-faq-question-ribbon"] .builder-faq-entries { display:block; min-width:0; margin:1.75rem 0 0; padding:0; }
.builder-faq[data-layout="section-faq-question-ribbon"] .builder-faq-entries > details { min-width:0; max-width:100%; padding:0; border:0; border-radius:0; overflow:visible; }
.builder-faq[data-layout="section-faq-question-ribbon"] summary { min-height:44px; max-width:100%; padding:.75rem .25rem; font:inherit; font-weight:700; line-height:1.6; list-style-position:inside; overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-question-ribbon"] .content-copy { min-width:0; max-width:none; margin:0; padding:.5rem .25rem 1.25rem; line-height:1.8; overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-question-ribbon"] summary:focus-visible { outline:3px solid var(--builder-ink,currentColor); outline-offset:4px; border-radius:.15rem; }

/* Each disclosure keeps its own box, semantics and ordinary open attribute. */
.builder-faq[data-layout="section-faq-question-ribbon"] .builder-faq-entries > details { display:inline-block; vertical-align:top; width:fit-content; margin:0 1.25rem .75rem 0; border-block-end:1px solid currentColor; }
.builder-faq[data-layout="section-faq-question-ribbon"] .builder-faq-entries > details[open] { display:block; width:auto; margin:1rem 0 1.5rem; border-block:1px solid currentColor; }
.builder-faq[data-layout="section-faq-question-ribbon"] details[open] > .content-copy { max-width:78ch; padding-block-start:.25rem; }

CSS;
    }
}
