<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Flowing reference notes, a headline action and a chapter-led illustrated spread. */
final class ReferenceAndAction
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-facts-opening-term-notes"],[data-layout="section-cta-headline-conversation"],[data-layout="section-content-chapter-working-spread"]){container-type:inline-size}
[data-builder-block]:is([data-layout="section-cta-headline-conversation"],[data-layout="section-content-chapter-working-spread"]) > .shell.row{min-width:0;margin-inline:auto;margin-block:0;padding-inline:1.25rem}
[data-builder-block]:is([data-layout="section-cta-headline-conversation"],[data-layout="section-content-chapter-working-spread"]) .builder-block-copy{min-width:0;width:100%;max-width:none;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-facts-opening-term-notes"],[data-layout="section-cta-headline-conversation"],[data-layout="section-content-chapter-working-spread"]) :is(h2,.content-copy){overflow-wrap:normal;word-break:normal;hyphens:manual}

/* A term owns the opening lines, rather than a fixed column through its definition. */
.builder-facts[data-layout="section-facts-opening-term-notes"] h2{font-size:clamp(1.4rem,3vw,2rem);line-height:1.25}
.builder-facts[data-layout="section-facts-opening-term-notes"] .builder-fact-list{display:block;max-width:66ch;min-width:0;margin:1.75rem 0 0;padding:0;list-style:none}
.builder-facts[data-layout="section-facts-opening-term-notes"] .builder-fact-list > li{display:flow-root;min-width:0;width:100%;max-width:100%;margin:0 0 1.75rem;padding:0 0 1.25rem;border:0;border-block-end:1px solid currentColor;border-radius:0;overflow-wrap:normal;word-break:normal}
.builder-facts[data-layout="section-facts-opening-term-notes"] .builder-fact-list > li > strong{display:block;margin:0 0 .6rem;font-size:1.5rem;line-height:1.2;font-weight:700;overflow-wrap:normal;word-break:normal}
.builder-facts[data-layout="section-facts-opening-term-notes"] .builder-fact-list > li > span{display:block;margin:0;font-size:1rem;line-height:1.85;overflow-wrap:normal;word-break:normal}
@container(min-width:48em){
 .builder-facts[data-layout="section-facts-opening-term-notes"] .builder-fact-list > li > strong{float:inline-start;max-width:9ch;margin:.1rem 1.2rem .5rem 0;font-size:2.4rem;line-height:1.15}
}

/* The genuine contact link completes the large opening statement, with the brief below. */
.builder-cta[data-layout="section-cta-headline-conversation"] > .shell.row{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:flex-start;gap:.35rem .65rem;max-width:68rem}
.builder-cta[data-layout="section-cta-headline-conversation"] .builder-block-copy{display:contents}
.builder-cta[data-layout="section-cta-headline-conversation"] h2{order:0;flex:0 1 auto;width:auto;min-width:0;max-width:100%;margin:0;padding:0;font-size:clamp(1.5rem,3.2vw,2.6rem);font-weight:650;line-height:1.45}
.builder-cta[data-layout="section-cta-headline-conversation"] .builder-cta-button{order:1;display:inline-flex;align-items:center;flex:0 1 auto;width:auto;min-width:0;max-width:100%;min-height:44px;margin:0;padding:0;background:transparent;color:var(--builder-ink);border:0;border-radius:0;font-size:clamp(1.5rem,3.2vw,2.6rem);font-weight:650;line-height:1.45;white-space:normal;overflow-wrap:normal;word-break:normal;text-decoration:underline;text-underline-offset:.16em;text-decoration-thickness:.055em}
.builder-cta[data-layout="section-cta-headline-conversation"] .builder-cta-button:focus-visible{outline:3px solid var(--builder-ink,currentColor);outline-offset:4px}
.builder-cta[data-layout="section-cta-headline-conversation"] .content-copy{order:2;flex:0 0 100%;width:100%;min-width:0;max-width:78ch;margin:1.2rem 0 0;padding:0;font-size:1rem;line-height:1.85}

/* The title keeps its own column while illustration and prose continue through the working spread. */
[data-builder-block][data-layout="section-content-chapter-working-spread"] > .shell.row{display:block;max-width:72rem}
[data-builder-block][data-layout="section-content-chapter-working-spread"] .builder-block-copy{display:flow-root}
[data-builder-block][data-layout="section-content-chapter-working-spread"] h2{margin:0 0 1.5rem;padding:0;font-size:clamp(1.45rem,2.6vw,2.3rem);line-height:1.25}
[data-builder-block][data-layout="section-content-chapter-working-spread"] .content-copy{display:block;min-width:0;max-width:none;margin:0;padding:0;font-size:1rem;line-height:1.85;orphans:3;widows:3}
[data-builder-block][data-layout="section-content-chapter-working-spread"] .hero-image{display:block;width:100%;max-width:42rem;min-width:0;margin:0 0 1.25rem;padding:0;break-inside:avoid}
[data-builder-block][data-layout="section-content-chapter-working-spread"] .hero-image img{display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
@container(min-width:66em){
 [data-builder-block][data-layout="section-content-chapter-working-spread"] .builder-block-copy{columns:3;column-gap:2rem;column-rule:1px solid currentColor}
 [data-builder-block][data-layout="section-content-chapter-working-spread"] h2{break-after:column;margin:0;font-size:clamp(1.65rem,2.7vw,2.3rem)}
 [data-builder-block][data-layout="section-content-chapter-working-spread"] .hero-image{max-width:none}
}
CSS;
    }
}
