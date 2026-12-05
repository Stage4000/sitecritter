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
CSS;
 }
}
