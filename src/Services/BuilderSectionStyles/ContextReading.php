<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;
final class ContextReading
{
 public static function css(): string
 {
  return <<<'CSS'
[data-builder-block][data-layout="section-content-approval-reading-boundary"] { container-type:inline-size;container-name:context-reading; }
[data-builder-block][data-layout="section-content-approval-reading-boundary"] > .shell.row { display:block;min-width:0;margin:0 auto;padding-inline:20px; }
[data-builder-block][data-layout="section-content-approval-reading-boundary"] .builder-block-copy { width:100%;max-width:none;min-width:0;margin:0;padding:0; }
[data-builder-block][data-layout="section-content-approval-reading-boundary"] h2 { margin:0 0 1.5rem;max-width:32ch;line-height:1.25;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-content-approval-reading-boundary"] .hero-image { width:100%;max-width:100%;margin:0 0 1.5rem;padding:0; }
[data-builder-block][data-layout="section-content-approval-reading-boundary"] .hero-image img { display:block;width:100%;max-width:100%;height:auto;max-height:24rem;margin:0;object-fit:contain;border-radius:0;box-shadow:none; }
[data-builder-block][data-layout="section-content-approval-reading-boundary"] .content-copy { min-width:0;width:100%;max-width:none;margin:0;line-height:1.8;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-content-approval-reading-boundary"] .content-copy p { min-width:0;margin:0 0 1.5rem;orphans:3;widows:3; }
[data-builder-block][data-layout="section-content-menu-field-notes"] { container-type:inline-size;container-name:context-reading; }
[data-builder-block][data-layout="section-content-menu-field-notes"] > .shell.row { display:block;min-width:0;margin:0 auto;padding-inline:20px; }
[data-builder-block][data-layout="section-content-menu-field-notes"] .builder-block-copy { width:100%;max-width:none;min-width:0;margin:0;padding:0; }
[data-builder-block][data-layout="section-content-menu-field-notes"] h2 { margin:0 0 1.5rem;max-width:32ch;line-height:1.25;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-content-menu-field-notes"] .hero-image { width:100%;max-width:100%;margin:0 0 1.5rem;padding:0; }
[data-builder-block][data-layout="section-content-menu-field-notes"] .hero-image img { display:block;width:100%;max-width:100%;height:auto;max-height:24rem;margin:0;object-fit:contain;border-radius:0;box-shadow:none; }
[data-builder-block][data-layout="section-content-menu-field-notes"] .content-copy { min-width:0;width:100%;max-width:none;margin:0;line-height:1.8;overflow-wrap:anywhere; }
[data-builder-block][data-layout="section-content-menu-field-notes"] .content-copy p { min-width:0;margin:0 0 1.5rem;orphans:3;widows:3; }
[data-builder-block][data-layout="section-content-approval-reading-boundary"] .hero-image { padding-block:1rem;border-block:1px solid currentColor; }
[data-builder-block][data-layout="section-content-approval-reading-boundary"] .content-copy p { max-width:70ch;margin-inline:auto; }
[data-builder-block][data-layout="section-content-approval-reading-boundary"] .builder-reading-after > p:first-child { max-width:none;padding:1.25rem 0;border-block:2px solid currentColor;font-size:1.15em;line-height:1.75;color:var(--builder-ink); }
[data-builder-block][data-layout="section-content-menu-field-notes"] :is(.builder-reading-before,.builder-reading-after) > p:nth-child(2) { padding:1rem;border:1px solid currentColor;color:var(--builder-ink); }
@container context-reading (min-width:64em) {
 [data-builder-block][data-layout="section-content-approval-reading-boundary"] .builder-reading-after > p:first-child { padding:1.5rem 2rem;font-size:1.4em; }
 [data-builder-block][data-layout="section-content-menu-field-notes"] .builder-block-copy:has(>.hero-image) { display:grid;grid-template-columns:minmax(0,1fr) minmax(0,4fr);gap:0 2rem;align-items:start; }
 [data-builder-block][data-layout="section-content-menu-field-notes"] h2 { grid-column:1/-1; }
 [data-builder-block][data-layout="section-content-menu-field-notes"] .hero-image { grid-column:1;grid-row:2;margin:0;padding-block:1rem;border-block:1px solid currentColor; }
 [data-builder-block][data-layout="section-content-menu-field-notes"] .content-copy { grid-column:2;grid-row:2; }
 [data-builder-block][data-layout="section-content-menu-field-notes"] :is(.builder-reading-before,.builder-reading-after) { display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:0 1.5rem;align-items:start;margin-block-end:2rem;padding-block-end:.5rem;border-block-end:1px solid currentColor; }
 [data-builder-block][data-layout="section-content-menu-field-notes"] :is(.builder-reading-before,.builder-reading-after) > p { grid-column:1; }
 [data-builder-block][data-layout="section-content-menu-field-notes"] :is(.builder-reading-before,.builder-reading-after) > p:nth-child(2) { grid-column:2;grid-row:1 / 3; }
 [data-builder-block][data-layout="section-content-menu-field-notes"] :is(.builder-reading-before,.builder-reading-after) > p:nth-child(3) { grid-row:2; }
}
/* A short kitchen note has no picture or columns to divide. Set the
   invitation and its explanation side by side when the block has room. */
[data-builder-block][data-layout="section-content-menu-field-notes"] {
    --note-paper:#fcf7ed;
    --note-ink:#392720;
    --note-rule:#925944;
}
[data-builder-block][data-layout="section-content-menu-field-notes"][data-tone="dark"] {
    --note-paper:#27201e;
    --note-ink:#fff6e5;
    --note-rule:#dfb995;
}
[data-builder-block][data-layout="section-content-menu-field-notes"][data-tone="tint"] {
    --note-paper:#edf1e9;
    --note-ink:#203c32;
    --note-rule:#53694b;
}
[data-builder-block][data-layout="section-content-menu-field-notes"]:has(.builder-block-copy > h2):has(.content-copy):not(:has(.hero-image,.builder-reading-before)) {
    background:var(--note-paper);
    color:var(--note-ink);
}
[data-builder-block][data-layout="section-content-menu-field-notes"] .builder-block-copy:has(>h2):has(>.content-copy):not(:has(.hero-image,.builder-reading-before)) {
    display:grid;
    gap:1.25rem;
    align-items:center;
    padding-block:clamp(1.6rem,4.5cqi,3.75rem);
    border-block:1px solid var(--note-rule);
    color:var(--note-ink);
}
[data-builder-block][data-layout="section-content-menu-field-notes"] .builder-block-copy:has(>.content-copy):not(:has(.hero-image,.builder-reading-before)) h2 {
    min-width:0;
    margin:0;
    max-width:17ch;
    font-family:var(--sc-text-heading-family,Georgia,serif);
    font-size:var(--sc-text-heading-size,clamp(1.9rem,4cqi,3rem));
    font-weight:500;
    line-height:1.09;
    letter-spacing:-.035em;
    text-wrap:balance;
    color:inherit;
}
[data-builder-block][data-layout="section-content-menu-field-notes"] .builder-block-copy:has(>h2):not(:has(.hero-image,.builder-reading-before)) .content-copy {
    color:inherit;
    max-width:56ch;
    font-family:var(--sc-text-body-family,inherit);
    font-size:var(--sc-text-body-size,clamp(1.025rem,1.65cqi,1.25rem));
    line-height:1.68;
    text-wrap:pretty;
}
@container context-reading (min-width:49em) {
    [data-builder-block][data-layout="section-content-menu-field-notes"] .builder-block-copy:has(>h2):has(>.content-copy):not(:has(.hero-image,.builder-reading-before)) {
        grid-template-columns:minmax(0,4fr) minmax(0,7fr);
        column-gap:clamp(2rem,6cqi,5rem);
    }
    [data-builder-block][data-layout="section-content-menu-field-notes"] .builder-block-copy:has(>.content-copy):not(:has(.hero-image,.builder-reading-before)) h2 {
        grid-column:1;
    }
    [data-builder-block][data-layout="section-content-menu-field-notes"] .builder-block-copy:has(>h2):not(:has(.hero-image,.builder-reading-before)) .content-copy {
        grid-column:2;
        grid-row:1;
    }
}
/* Give the picture its own column and keep the courses in reading order. */
[data-builder-block][data-layout="section-content-menu-field-notes"]:has(.hero-image):not(:has(.content-copy p:nth-child(3))){background:var(--note-paper);--builder-ink:var(--note-ink);--muted:var(--note-ink);color:var(--note-ink)}
[data-builder-block][data-layout="section-content-menu-field-notes"]:has(.hero-image):not(:has(.content-copy p:nth-child(3))) .builder-block-copy:has(>.hero-image) h2{font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(2rem,4.8cqi,3.65rem));font-weight:400;line-height:1.09;letter-spacing:-.036em;max-width:16ch;text-wrap:balance}
[data-builder-block][data-layout="section-content-menu-field-notes"]:has(.hero-image):not(:has(.content-copy p:nth-child(3))) .hero-image img{max-height:none;aspect-ratio:6/5;object-fit:cover;border-radius:0 min(7rem,17cqi) 0 0}
[data-builder-block][data-layout="section-content-menu-field-notes"]:has(.hero-image):not(:has(.content-copy p:nth-child(3))) .hero-image+.content-copy :is(.builder-reading-before,.builder-reading-after){display:block;padding:0;margin:0;border:0}
[data-builder-block][data-layout="section-content-menu-field-notes"]:has(.hero-image):not(:has(.content-copy p:nth-child(3))) .hero-image+.content-copy p{max-width:52ch;margin:0;padding:1.1rem 0;border:0;border-block-start:1px solid var(--note-rule)}
@container context-reading (min-width:48em) {
 [data-builder-block][data-layout="section-content-menu-field-notes"]:has(.hero-image):not(:has(.content-copy p:nth-child(3))) .builder-block-copy:has(>.hero-image){display:grid;grid-template-columns:minmax(0,6fr) minmax(0,5fr);column-gap:clamp(2.2rem,6cqi,5rem);align-items:center}
 [data-builder-block][data-layout="section-content-menu-field-notes"]:has(.hero-image):not(:has(.content-copy p:nth-child(3))) .builder-block-copy:has(>.hero-image) h2{grid-area:1/2;align-self:end}
 [data-builder-block][data-layout="section-content-menu-field-notes"]:has(.hero-image):not(:has(.content-copy p:nth-child(3))) .hero-image{grid-column:1;grid-row:1/3;margin:0;padding:0;border:0}
 [data-builder-block][data-layout="section-content-menu-field-notes"]:has(.hero-image):not(:has(.content-copy p:nth-child(3))) .content-copy{grid-area:2/2;align-self:start}
}
CSS;
 }
}
