<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Whole-image spines, natural essay columns, subject plates and picture bookmarks. */
final class PictureRouteFolios
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]){container-type:inline-size;container-name:picture-folio;--folio-paper:#f3f1e8;--folio-ink:#172c3a;--folio-muted:#40596b}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) > .shell{max-width:78rem;padding-inline:clamp(16px,4vw,48px);margin-inline:auto}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) > .shell > h2{max-width:20ch;margin:0;font-family:var(--sc-text-display-family,Georgia,serif);font-size:var(--sc-text-display-size,clamp(2.35rem,5.7vw,4.7rem));font-weight:500;line-height:1.08;letter-spacing:-.045em}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-structured-list{display:grid;grid-template-columns:minmax(0,1fr);gap:2rem;min-width:0;margin:2.75rem 0 0;padding:0}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry{display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;align-content:start;width:100%;max-width:100%;min-width:0;margin:0;padding:24px;border:0;border-radius:0;background:var(--folio-paper);color:var(--folio-ink);--builder-ink:var(--folio-ink);--muted:var(--folio-muted);overflow:visible;box-sizing:border-box}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry-copy{display:contents}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry :is(h3,.content-copy,.builder-entry-action){min-width:0;max-width:100%;margin:0;overflow-wrap:anywhere;word-break:normal}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry h3{font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(1.8rem,3.5vw,2.7rem));font-weight:500;line-height:1.12;letter-spacing:-.035em}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry .content-copy{max-width:none;font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1.03rem);line-height:1.8}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry-image{display:block;width:100%;max-width:100%;height:auto;min-width:0;margin:0;border:0;border-radius:0;aspect-ratio:auto;object-fit:contain;box-shadow:none}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry-action{display:inline-flex;align-items:center;justify-content:center;justify-self:start;align-self:start;min-height:48px;width:auto;max-width:100%;margin:0;padding:.8rem 16px;border:1px solid var(--accent);border-radius:0;background:var(--accent);color:var(--accent-text);font-family:var(--sc-text-body-family,system-ui,sans-serif);font-size:var(--sc-text-body-size,1rem);font-weight:650;line-height:1.5;white-space:normal;text-align:center;text-decoration:none;box-sizing:border-box}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry-action:hover{text-decoration:underline;text-underline-offset:.15em}
.builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry-action:focus-visible{outline:3px solid var(--folio-ink);outline-offset:4px}
/* A picture spine separates the large subject from its practical enquiry. */
.builder-cards[data-layout="section-cards-picture-spine-briefs"] .builder-entry{border-block-start:2px solid currentColor}
.builder-cards[data-layout="section-cards-picture-spine-briefs"] .builder-entry h3{padding-inline-start:16px;border-inline-start:6px solid var(--accent)}
/* Complete articles flow down columns; heights are owned by their copy. */
.builder-cards[data-layout="section-cards-image-essay-columns"] .builder-entry{display:block;padding:0;border-block-end:5px solid var(--accent);--folio-paper:#183b34;--folio-ink:#f6f2e6;--folio-muted:#dce8df}
.builder-cards[data-layout="section-cards-image-essay-columns"] .builder-entry-copy{display:block;padding:24px}
.builder-cards[data-layout="section-cards-image-essay-columns"] .builder-entry .builder-entry-copy > h3{margin:0 0 1.25rem}
.builder-cards[data-layout="section-cards-image-essay-columns"] .builder-entry .content-copy{margin:0 0 1.5rem}
.builder-cards[data-layout="section-cards-image-essay-columns"] .builder-entry-action{background:#f6f2e6;color:#183b34;border-color:#f6f2e6}
/* Image and subject become one plate; the action stays with preparation. */
.builder-cards[data-layout="section-cards-subject-caption-spreads"] .builder-entry{border-block-end:5px solid var(--accent)}
/* The native action is a bookmark on the image opening, not the whole record. */
.builder-cards[data-layout="section-cards-image-bookmark-openings"] .builder-entry{border:1px solid currentColor}
.builder-cards[data-layout="section-cards-image-bookmark-openings"] .builder-entry h3{font-family:var(--sc-text-heading-family,system-ui,sans-serif);font-weight:600;letter-spacing:-.045em}
@container picture-folio (min-width:60em){
 .builder-cards[data-layout="section-cards-picture-spine-briefs"] .builder-entry:has(>img){grid-template-columns:minmax(0,3fr) minmax(0,5fr) minmax(0,4fr);gap:1.5rem 2rem;padding:2rem}
 .builder-cards[data-layout="section-cards-picture-spine-briefs"] .builder-entry:has(>img) h3{grid-column:1;grid-row:1/3;align-self:center;font-size:var(--sc-text-heading-size,2.7rem)}
 .builder-cards[data-layout="section-cards-picture-spine-briefs"] .builder-entry:has(>img) > img{grid-column:2;grid-row:1/3;align-self:center;max-height:28rem}
 .builder-cards[data-layout="section-cards-picture-spine-briefs"] .builder-entry:has(>img) .content-copy{grid-column:3;grid-row:1;align-self:end}
 .builder-cards[data-layout="section-cards-picture-spine-briefs"] .builder-entry:has(>img) .builder-entry-action{grid-column:3;grid-row:2}
 .builder-cards[data-layout="section-cards-image-essay-columns"] .builder-structured-list:has(>.builder-entry:nth-child(2)){display:block;columns:2;column-gap:2.5rem}
 .builder-cards[data-layout="section-cards-image-essay-columns"] .builder-structured-list:has(>.builder-entry:nth-child(2)) > .builder-entry{display:block;break-inside:avoid;margin-block-end:2.5rem}
 .builder-cards[data-layout="section-cards-subject-caption-spreads"] .builder-entry:has(>img){grid-template-columns:minmax(0,7fr) minmax(0,5fr);gap:0 2.5rem;padding:2rem}
 .builder-cards[data-layout="section-cards-subject-caption-spreads"] .builder-entry:has(>img) > img{grid-column:1;grid-row:1;align-self:end}
 .builder-cards[data-layout="section-cards-subject-caption-spreads"] .builder-entry:has(>img) h3{grid-column:1;grid-row:2;padding:1.5rem 24px;background:#183b34;color:#f6f2e6;font-size:var(--sc-text-heading-size,2.5rem);align-self:stretch}
 .builder-cards[data-layout="section-cards-subject-caption-spreads"] .builder-entry:has(>img) .content-copy{grid-column:2;grid-row:1;align-self:center;padding-block:1.5rem;border-block-start:5px solid var(--accent)}
 .builder-cards[data-layout="section-cards-subject-caption-spreads"] .builder-entry:has(>img) .builder-entry-action{grid-column:2;grid-row:2;align-self:center}
 .builder-cards[data-layout="section-cards-image-bookmark-openings"] .builder-entry:has(>img){grid-template-columns:minmax(0,8fr) minmax(0,3fr);gap:2rem;padding:2rem}
 .builder-cards[data-layout="section-cards-image-bookmark-openings"] .builder-entry:has(>img) > img{grid-column:1;grid-row:1;align-self:center}
 .builder-cards[data-layout="section-cards-image-bookmark-openings"] .builder-entry:has(>img) .builder-entry-action{grid-column:2;grid-row:1;align-self:stretch;justify-self:stretch;position:relative;min-height:12rem;padding:3rem 24px;font-family:var(--sc-text-heading-family,system-ui,sans-serif);font-size:var(--sc-text-heading-size,2rem);font-weight:600;line-height:1.15;letter-spacing:-.035em}
 .builder-cards[data-layout="section-cards-image-bookmark-openings"] .builder-entry:has(>img) .builder-entry-action::after{content:"";position:absolute;inset-inline-end:20px;inset-block-start:20px;width:20px;height:20px;border:3px solid currentColor;border-radius:50%;box-sizing:border-box;pointer-events:none}
 .builder-cards[data-layout="section-cards-image-bookmark-openings"] .builder-entry:has(>img) h3{grid-column:1;grid-row:2;font-size:var(--sc-text-heading-size,3.3rem);max-width:18ch;align-self:start}
 .builder-cards[data-layout="section-cards-image-bookmark-openings"] .builder-entry:has(>img) .content-copy{grid-column:2;grid-row:2}
 .builder-cards[data-layout="section-cards-image-bookmark-openings"] .builder-entry:has(>img):not(:has(.builder-entry-action)) > img{grid-column:1/-1;max-height:36rem}
}
@container picture-folio (max-width:24em){
 .builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) > .shell > h2{font-size:var(--sc-text-display-size,clamp(1.7rem,12cqi,4rem))}
 .builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry{padding:16px}
 .builder-cards[data-layout="section-cards-image-essay-columns"] .builder-entry-copy{padding:16px}
 .builder-cards:is([data-layout="section-cards-picture-spine-briefs"],[data-layout="section-cards-image-essay-columns"],[data-layout="section-cards-subject-caption-spreads"],[data-layout="section-cards-image-bookmark-openings"]) .builder-entry h3{font-size:var(--sc-text-heading-size,clamp(1.3rem,9cqi,2.7rem))}
}
CSS;
    }
}
