<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Original working principles in three independently composed reading structures. */
final class QuotationDiscovery
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]){--qd-paper:#f4f1e9;--qd-ink:#253d35;--qd-muted:#4c5c52;--qd-line:#b2bcb1;--qd-panel:#fffdf7;--builder-ink:var(--qd-ink);--muted:var(--qd-muted);background:var(--qd-paper);color:var(--qd-ink);container-type:inline-size;container-name:quotation-discovery;padding-block:clamp(2.5rem,6vw,5rem)}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"])[data-tone="tint"]{--qd-paper:#e7eee7;--qd-panel:#f5f9f3}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"])[data-tone="dark"]{--qd-paper:#182d26;--qd-ink:#f5f3e8;--qd-muted:#c8d6ca;--qd-line:#738e7d;--qd-panel:#263f33}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"])>.shell{max-width:76rem;margin:auto;padding-inline:clamp(1rem,4vw,3rem)}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"])>.shell>h2{max-width:22ch;margin:0 0 2.5rem;font-size:clamp(2rem,4vw,3.25rem);line-height:1.08;font-weight:750;letter-spacing:-.045em;overflow-wrap:anywhere}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]) .builder-structured-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:2rem;margin:0;padding:0}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]) .builder-structured-list>.builder-entry{display:grid;min-width:0;width:auto;max-width:100%;margin:0;padding:0;border:0;border-radius:0;background:transparent;box-shadow:none;color:inherit;gap:1.5rem;overflow-wrap:anywhere}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]) blockquote{min-width:0;max-width:100%;margin:0;padding:0}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]) blockquote p{margin:0;font-size:1.125rem;line-height:1.65;max-width:48ch;overflow-wrap:anywhere}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]) figcaption{display:flex;flex-direction:column;gap:.75rem;min-width:0;line-height:1.45}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]) figcaption strong{font-size:1.5rem;line-height:1.15;font-weight:750;letter-spacing:-.035em}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]) figcaption span{font-size:.875rem;line-height:1.5;color:var(--qd-muted)}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]) .builder-entry-image{display:block;max-width:100%;width:100%;height:auto;aspect-ratio:auto;object-fit:contain;border-radius:0;margin:0;box-shadow:none}
/* An index of named practices: the headword, rather than the quotation, leads. */
.builder-testimonials[data-layout="section-testimonials-principle-headwords"] .builder-structured-list>.builder-entry{grid-template-columns:minmax(0,1fr);align-content:start;border-block-start:5px solid var(--accent);padding-block-start:1.25rem;gap:1.5rem}
.builder-testimonials[data-layout="section-testimonials-principle-headwords"] figcaption{grid-row:1;gap:1.5rem}
.builder-testimonials[data-layout="section-testimonials-principle-headwords"] figcaption strong{font-size:clamp(2.5rem,4.7vw,4rem);max-width:none;line-height:1;letter-spacing:-.055em}
.builder-testimonials[data-layout="section-testimonials-principle-headwords"] figcaption span{order:-1}
.builder-testimonials[data-layout="section-testimonials-principle-headwords"] blockquote{grid-row:2}
.builder-testimonials[data-layout="section-testimonials-principle-headwords"] .builder-entry-image{grid-row:3;width:6rem;justify-self:start}
/* A complete illustrative plate precedes a source-first reading in its facing leaf. */
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] .builder-structured-list>.builder-entry{gap:1.25rem;padding-block-end:2rem;border-block-end:1px solid var(--qd-line)}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] .builder-entry-image{grid-row:1}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] figcaption{grid-row:2}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] blockquote{grid-row:3;padding-inline-start:1.25rem;border-inline-start:3px solid var(--accent)}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] .builder-entry:not(:has(>.builder-entry-image)) figcaption{grid-row:1}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] .builder-entry:not(:has(>.builder-entry-image)) blockquote{grid-row:2}
/* A named source tab, image stage and opaque cut-in statement form one spread. */
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] .builder-structured-list.row{gap:3rem}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] .builder-structured-list>.builder-entry{gap:0;grid-template-columns:minmax(0,1fr)}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] figcaption{grid-row:1;padding:1.25rem 1.5rem;background:var(--qd-ink);color:var(--qd-paper);max-width:35rem;border-block-start:4px solid var(--accent)}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] figcaption span{color:inherit}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] .builder-entry-image{grid-row:2}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] blockquote{grid-row:3;padding:1.5rem;background:var(--qd-panel);border-inline-start:4px solid var(--accent)}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] blockquote p{font-size:clamp(1.25rem,2.4vw,1.75rem);line-height:1.45;letter-spacing:-.02em}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] .builder-entry:not(:has(>.builder-entry-image)) blockquote{grid-row:2;margin-inline-start:1rem}
@container quotation-discovery (min-width:52em){
.builder-testimonials[data-layout="section-testimonials-principle-headwords"] .builder-structured-list.row{grid-template-columns:repeat(3,minmax(0,1fr));gap:2.5rem}
.builder-testimonials[data-layout="section-testimonials-principle-headwords"] .builder-entry:only-child{grid-column:1/-1;max-width:40rem}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] .builder-structured-list>.builder-entry{grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);grid-template-rows:auto 1fr;column-gap:3rem;row-gap:1.5rem;padding-block-end:3rem}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] .builder-entry-image{grid-column:1;grid-row:1/3;align-self:start}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] figcaption{grid-column:2;grid-row:1;align-self:end;padding-block-start:1rem}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] figcaption strong{font-size:clamp(1.75rem,3.5vw,2.75rem);max-width:16ch}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] blockquote{grid-column:2;grid-row:2;align-self:start}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] .builder-entry:not(:has(>.builder-entry-image)){grid-template-columns:minmax(0,1fr);gap:1.25rem;max-width:46rem}
.builder-testimonials[data-layout="section-testimonials-principle-image-folios"] .builder-entry:not(:has(>.builder-entry-image)) :is(figcaption,blockquote){grid-column:1}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] .builder-entry-image{max-width:85%;grid-row:2;grid-column:1}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] blockquote{grid-column:1;grid-row:3;width:62%;justify-self:end;margin-block-start:-4rem;position:relative;padding:2rem 2.5rem}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] .builder-entry:not(:has(>.builder-entry-image)) blockquote{grid-row:2;margin-block-start:0}
}
@container quotation-discovery (max-width:22em){
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"])>.shell>h2{font-size:max(1rem,9cqi)}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]) figcaption strong{font-size:max(1rem,9cqi);max-width:none}
.builder-testimonials:is([data-layout="section-testimonials-principle-headwords"],[data-layout="section-testimonials-principle-image-folios"],[data-layout="section-testimonials-principle-cut-in-spreads"]) blockquote p{font-size:max(1rem,5.8cqi)}
.builder-testimonials[data-layout="section-testimonials-principle-cut-in-spreads"] :is(figcaption,blockquote){padding:1rem}
}
CSS;
    }
}
