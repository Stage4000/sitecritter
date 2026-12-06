<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;
final class CoverageCards
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"]){container-type:inline-size;container-name:coverage-cards;--coverage-paper:#fff}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"])[data-tone="tint"]{--coverage-paper:#edf5fa}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"])[data-tone="dark"]{--coverage-paper:#152a36}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"]) .builder-structured-list{display:block;margin:2rem 0 0;padding:0;min-width:0}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"]) .builder-entry{display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;width:100%;max-width:100%;min-width:0;margin:0 0 3rem;padding:0;border:0;border-radius:0;overflow:visible}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"]) .builder-entry-copy{display:contents}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"]) :is(h2,h3,.content-copy,.builder-entry-action){min-width:0;max-width:100%;overflow-wrap:anywhere}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"]) h3{margin:0;font-size:1.65rem;line-height:1.2}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"]) .content-copy{margin:0;max-width:none;line-height:1.8}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"]) .builder-entry-image{display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"]) .builder-entry-action{display:inline-flex;justify-content:center;align-items:center;justify-self:start;min-height:44px;margin:0;padding:.8rem 1.1rem;line-height:1.5;white-space:normal;background:var(--accent);color:var(--accent-text)}
.builder-cards:is([data-layout="section-cards-picture-edge-headlines"],[data-layout="section-cards-invitation-first-briefs"]) .builder-entry-action:focus-visible{outline:3px solid var(--builder-ink,currentColor);outline-offset:4px}
.builder-cards[data-layout="section-cards-picture-edge-headlines"] h3{grid-row:2}
.builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry-image{grid-row:1}
.builder-cards[data-layout="section-cards-picture-edge-headlines"] .content-copy{grid-row:3}
.builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry-action{grid-row:4}
.builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry:not(:has(>.builder-entry-image)) h3{grid-row:1}
.builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry:not(:has(>.builder-entry-image)) .content-copy{grid-row:2}
.builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry:not(:has(>.builder-entry-image)) .builder-entry-action{grid-row:3}
.builder-cards[data-layout="section-cards-invitation-first-briefs"] .builder-entry{padding-block:1.5rem;border-block-start:1px solid currentColor}
.builder-cards[data-layout="section-cards-invitation-first-briefs"] .builder-entry-action{grid-row:1;justify-self:stretch;justify-content:flex-start;padding:.2rem 0 1rem;border:0;border-block-end:2px solid currentColor;border-radius:0;background:transparent;color:inherit;text-align:start;font-size:clamp(1.9rem,4.4vw,3.2rem);font-weight:700;line-height:1.15;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:.16em}
.builder-cards[data-layout="section-cards-invitation-first-briefs"] h3{grid-row:2;font-size:1.05rem;line-height:1.5}
.builder-cards[data-layout="section-cards-invitation-first-briefs"] .content-copy{grid-row:3}
.builder-cards[data-layout="section-cards-invitation-first-briefs"] .builder-entry-image{grid-row:4;max-width:24rem;max-height:16rem;justify-self:start}
@container coverage-cards (min-width:58em){
 .builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry{grid-template-columns:minmax(0,4fr) minmax(0,5fr) minmax(0,3fr);gap:1.5rem 2rem}
 .builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry-image{grid-column:2/-1;grid-row:1}
 .builder-cards[data-layout="section-cards-picture-edge-headlines"] h3{grid-column:1/3;grid-row:1;position:relative;align-self:center;justify-self:start;max-width:17ch;margin:0;padding:1rem 1.5rem 1rem 0;font-size:clamp(2.4rem,4.4vw,3.5rem);line-height:1.08;background:var(--coverage-paper)}
 .builder-cards[data-layout="section-cards-picture-edge-headlines"] .content-copy{grid-column:1/3;grid-row:2}
 .builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry-action{grid-column:3;grid-row:2;align-self:start;justify-self:stretch}
 .builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry:not(:has(>.builder-entry-image)) h3{grid-column:1/-1;grid-row:1;max-width:25ch;padding:0;background:transparent}
 .builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry:not(:has(>.builder-entry-image)) .content-copy{grid-column:1/3;grid-row:2}
 .builder-cards[data-layout="section-cards-picture-edge-headlines"] .builder-entry:not(:has(>.builder-entry-image)) .builder-entry-action{grid-column:3;grid-row:2}
 .builder-cards[data-layout="section-cards-invitation-first-briefs"] .builder-entry{grid-template-columns:minmax(0,8fr) minmax(0,4fr);grid-template-rows:auto auto minmax(min-content,1fr);gap:1rem 2.5rem}
 .builder-cards[data-layout="section-cards-invitation-first-briefs"] .builder-entry-action{grid-column:1/-1;grid-row:1}
 .builder-cards[data-layout="section-cards-invitation-first-briefs"] h3{grid-column:1;grid-row:2}
 .builder-cards[data-layout="section-cards-invitation-first-briefs"] .content-copy{grid-column:1;grid-row:3}
 .builder-cards[data-layout="section-cards-invitation-first-briefs"] .builder-entry-image{grid-column:2;grid-row:2/4;align-self:center;max-width:100%;max-height:14rem}
 .builder-cards[data-layout="section-cards-invitation-first-briefs"] .builder-entry:not(:has(>.builder-entry-image)) .content-copy{grid-column:1/-1;max-width:75ch}
}
CSS;
    }
}
