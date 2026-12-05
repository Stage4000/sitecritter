<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

final class HandoverMargins
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block][data-layout="section-content-handover-marginal-record"]{container-type:inline-size;container-name:handover-margins}
[data-builder-block][data-layout="section-content-handover-marginal-record"]>.shell.row{display:block;min-width:0;margin-inline:auto;margin-block:0;padding-inline:1.25rem}
[data-builder-block][data-layout="section-content-handover-marginal-record"] .builder-block-copy{width:100%;max-width:none;min-width:0;margin:0;padding:0}
[data-builder-block][data-layout="section-content-handover-marginal-record"] h2{max-width:30ch;margin:0 0 1.5rem;line-height:1.25;overflow-wrap:anywhere}
[data-builder-block][data-layout="section-content-handover-marginal-record"] .hero-image{width:100%;max-width:36rem;margin:0 0 1.5rem;padding:0}
[data-builder-block][data-layout="section-content-handover-marginal-record"] .hero-image img{display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
[data-builder-block][data-layout="section-content-handover-marginal-record"] .content-copy{max-width:none;margin:0;line-height:1.8;overflow-wrap:anywhere}
[data-builder-block][data-layout="section-content-handover-marginal-record"] .content-copy p{margin:0 0 1.25rem;orphans:3;widows:3}
[data-builder-block][data-layout="section-content-handover-marginal-record"] :is(.builder-reading-before,.builder-reading-after){display:contents}
@container handover-margins (min-width:60em){
 [data-builder-block][data-layout="section-content-handover-marginal-record"] .builder-block-copy:has(.builder-reading-before>p:nth-child(3):last-child):has(.builder-reading-after>p:nth-child(3):last-child){display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:1.5rem 2.5rem}
 [data-builder-block][data-layout="section-content-handover-marginal-record"] .builder-block-copy:has(.builder-reading-after>p:nth-child(3):last-child)>h2{grid-column:1;grid-row:1;align-self:end;margin:0}
 [data-builder-block][data-layout="section-content-handover-marginal-record"] .builder-block-copy:has(.builder-reading-after>p:nth-child(3):last-child)>.hero-image{grid-column:2;grid-row:1;align-self:end;max-width:none;margin:0}
 [data-builder-block][data-layout="section-content-handover-marginal-record"] .builder-block-copy:has(.builder-reading-before>p:nth-child(3):last-child):has(.builder-reading-after>p:nth-child(3):last-child)>.content-copy{display:contents}
 [data-builder-block][data-layout="section-content-handover-marginal-record"] .builder-reading-before>p{grid-column:1;margin:0;padding-block-start:1rem;border-block-start:1px solid currentColor;font-size:1.0625rem}
 [data-builder-block][data-layout="section-content-handover-marginal-record"] .builder-reading-after>p{grid-column:2;margin:0;padding:1rem 0 0 1rem;border-inline-start:1px solid currentColor;font-size:.9375rem;line-height:1.8}
 [data-builder-block][data-layout="section-content-handover-marginal-record"] :is(.builder-reading-before,.builder-reading-after)>p:nth-child(1){grid-row:2}
 [data-builder-block][data-layout="section-content-handover-marginal-record"] :is(.builder-reading-before,.builder-reading-after)>p:nth-child(2){grid-row:3}
 [data-builder-block][data-layout="section-content-handover-marginal-record"] :is(.builder-reading-before,.builder-reading-after)>p:nth-child(3){grid-row:4}
 [data-builder-block][data-layout="section-content-handover-marginal-record"] .builder-block-copy:not(:has(>.hero-image))>h2{grid-column:1/-1}
}
CSS;
    }
}
