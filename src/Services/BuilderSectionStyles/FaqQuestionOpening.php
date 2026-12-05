<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;
final class FaqQuestionOpening
{
 public static function css(): string
 {
  return <<<'CSS'
.builder-faq[data-layout="section-faq-question-opening-reading"] { container-type:inline-size;container-name:faq-question-opening; }
.builder-faq[data-layout="section-faq-question-opening-reading"] .builder-faq-entries { display:block;min-width:0;margin:1.75rem 0 0;padding:0;border-block-start:2px solid currentColor; }
.builder-faq[data-layout="section-faq-question-opening-reading"] .builder-faq-entries > details { display:flow-root;min-width:0;width:100%;max-width:100%;margin:0;padding:0;border:0;border-block-end:1px solid currentColor;border-radius:0;overflow:visible; }
.builder-faq[data-layout="section-faq-question-opening-reading"] summary { min-height:44px;margin:0;padding:1rem .25rem;list-style-position:inside;font-size:1.15em;line-height:1.55;overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-question-opening-reading"] .content-copy { display:block;min-width:0;max-width:none;margin:0;padding:.5rem .25rem 1.5rem;line-height:1.8;overflow-wrap:anywhere; }
.builder-faq[data-layout="section-faq-question-opening-reading"] summary:focus-visible { outline:3px solid var(--builder-ink,currentColor);outline-offset:3px; }
@supports selector(details::details-content) {
 @container faq-question-opening (min-width:64em) {
  .builder-faq[data-layout="section-faq-question-opening-reading"] details[open]::details-content { display:contents; }
  .builder-faq[data-layout="section-faq-question-opening-reading"] details[open] > summary { float:inline-start;width:30%;margin:0 2rem 1rem 0;padding-block:1rem; }
  .builder-faq[data-layout="section-faq-question-opening-reading"] details[open] > .content-copy { padding-block-start:1rem; }
 }
}
CSS;
 }
}
