<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Two distinct quotation structures, using original studio principles. */
final class PrincipleArtDirection
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"]){--principle-paper:#f7f4ee;--principle-ink:#1b2e36;--principle-muted:#455963;--principle-rule:#b6c1c2;--builder-ink:var(--principle-ink);--muted:var(--principle-muted);background:var(--principle-paper);color:var(--principle-ink);container-type:inline-size;container-name:principle-reading;padding-block:clamp(2.5rem,6vw,5rem)}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"])[data-tone="tint"]{--principle-paper:#edf3f1}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"])[data-tone="dark"]{--principle-paper:#13242c;--principle-ink:#f3f5f4;--principle-muted:#cedbdc;--principle-rule:#718d96}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"])>.shell{max-width:76rem;margin:0 auto;padding-inline:clamp(1rem,4vw,3rem)}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"])>.shell>h2{max-width:18ch;margin:0 0 2rem;font-size:clamp(2rem,4.5vw,3.5rem);font-weight:800;line-height:1.04;letter-spacing:-.045em;overflow-wrap:anywhere}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"])>.shell>.builder-structured-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;margin:0;padding:0;min-width:0}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"]) .builder-structured-list>.builder-entry{position:relative;display:grid;grid-template-columns:minmax(0,1fr);width:auto;max-width:100%;min-width:0;margin:0;padding:1.5rem;border:0;border-radius:0;background:transparent;color:inherit;box-shadow:none}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"]) blockquote{min-width:0;max-width:100%;margin:0}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"]) blockquote p{margin:0;font-size:clamp(1.75rem,3.6vw,3rem);font-weight:750;line-height:1.12;letter-spacing:-.035em;overflow-wrap:anywhere}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"]) figcaption{display:grid;gap:.4rem;min-width:0;max-width:100%;font-size:.875rem;line-height:1.5;overflow-wrap:anywhere}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"]) figcaption strong{font-size:1rem;font-weight:750}
.builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"]) figcaption span{color:inherit}
.builder-testimonials[data-layout="section-testimonials-open-principle-posters"] .builder-structured-list>.builder-entry{grid-template-columns:minmax(0,1fr) auto;gap:1.5rem;background:var(--principle-ink);color:var(--principle-paper);padding:clamp(1.5rem,3vw,2.5rem)}
.builder-testimonials[data-layout="section-testimonials-open-principle-posters"] .builder-entry:nth-child(3n + 2){background:var(--accent);color:var(--accent-text)}
.builder-testimonials[data-layout="section-testimonials-open-principle-posters"] .builder-entry:nth-child(3n){background:transparent;color:var(--principle-ink);outline:1px solid var(--principle-rule);outline-offset:-1px}
.builder-testimonials[data-layout="section-testimonials-open-principle-posters"] blockquote{grid-column:1/-1;grid-row:1;padding-block-start:2.5rem;max-width:none;width:100%}
.builder-testimonials[data-layout="section-testimonials-open-principle-posters"] blockquote p{max-width:22ch}
.builder-testimonials[data-layout="section-testimonials-open-principle-posters"] figcaption{grid-column:1;grid-row:2;align-self:end;padding-block-start:1rem;border-block-start:1px solid currentColor}
.builder-testimonials[data-layout="section-testimonials-open-principle-posters"] .builder-entry-image{grid-column:2;grid-row:2;align-self:end;display:block;width:4rem;height:4rem;max-width:100%;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
.builder-testimonials[data-layout="section-testimonials-open-principle-posters"] .builder-entry::before{content:"";position:absolute;inset-block-start:1.5rem;inset-inline-end:1.5rem;width:2.25rem;height:2.25rem;border:2px solid currentColor;border-radius:50%;opacity:.65;pointer-events:none}
.builder-testimonials[data-layout="section-testimonials-open-principle-posters"] .builder-entry:nth-child(3n + 2)::before{border-radius:0;transform:rotate(45deg);width:1.75rem;height:1.75rem}
.builder-testimonials[data-layout="section-testimonials-open-principle-posters"] .builder-entry:nth-child(3n)::before{border-radius:0;border-width:0;background:repeating-linear-gradient(135deg,currentColor 0 3px,transparent 3px 8px)}
.builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] .builder-structured-list>.builder-entry{gap:1.5rem;padding:0 0 2rem;border-block-end:1px solid var(--principle-rule)}
.builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] blockquote{grid-column:1;grid-row:1;max-width:none;width:100%}
.builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] blockquote p{max-width:28ch}
.builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] .builder-entry-image{grid-column:1;grid-row:2;display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;aspect-ratio:auto;border-radius:.75rem;box-shadow:none}
.builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] figcaption{grid-column:1;grid-row:3;align-self:end;padding-block-start:1rem;border-block-start:4px solid var(--accent)}
.builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] .builder-entry:not(:has(>.builder-entry-image)) figcaption{grid-row:2;max-width:32rem}
@container principle-reading (min-width:54em){
 .builder-testimonials[data-layout="section-testimonials-open-principle-posters"]>.shell{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,2.3fr);gap:3.5rem;align-items:start}
 .builder-testimonials[data-layout="section-testimonials-open-principle-posters"]>.shell>h2{border-block-start:4px solid var(--accent);padding-block-start:1.5rem}
 .builder-testimonials[data-layout="section-testimonials-principle-reference-plates"]>.shell>.builder-structured-list.row{gap:3rem}
 .builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] .builder-structured-list>.builder-entry{grid-template-columns:minmax(0,2.4fr) minmax(0,1fr);gap:1.75rem 3rem;padding-block-end:3rem}
 .builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] blockquote{grid-column:1/-1}
 .builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] blockquote p{font-size:clamp(2rem,4.6vw,3.75rem)}
 .builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] figcaption{grid-column:2;grid-row:2;padding-block-start:1.5rem}
 .builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] figcaption strong{font-size:1.5rem;line-height:1.15;letter-spacing:-.025em}
 .builder-testimonials[data-layout="section-testimonials-principle-reference-plates"] .builder-entry:not(:has(>.builder-entry-image)) figcaption{grid-column:1/-1}
}
@container principle-reading (max-width:30em){
 .builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"])>.shell{padding-inline:12px}
 .builder-testimonials[data-layout="section-testimonials-open-principle-posters"] .builder-structured-list>.builder-entry{padding:1.1rem;gap:1rem}
 .builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"]) blockquote p{font-size:max(1rem,8.5cqi)}
}
@container principle-reading (max-width:18em){
 .builder-testimonials[data-layout="section-testimonials-open-principle-posters"] .builder-structured-list>.builder-entry{padding:12px;grid-template-columns:minmax(0,1fr)}
 .builder-testimonials[data-layout="section-testimonials-open-principle-posters"] .builder-entry-image{grid-column:1;grid-row:3}
 .builder-testimonials:is([data-layout="section-testimonials-open-principle-posters"],[data-layout="section-testimonials-principle-reference-plates"])>.shell>h2{font-size:max(1rem,9cqi)}
}
CSS;
    }
}
