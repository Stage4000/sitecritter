<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;
final class EditorialDecisions
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-content-opening-statement-study"],[data-layout="section-content-closing-record-study"]){container-type:inline-size;container-name:editorial-decisions}
[data-builder-block]:is([data-layout="section-content-opening-statement-study"],[data-layout="section-content-closing-record-study"])>.shell.row{display:block;margin-inline:auto;margin-block:0;padding-inline:1.25rem;min-width:0}
[data-builder-block]:is([data-layout="section-content-opening-statement-study"],[data-layout="section-content-closing-record-study"]) .builder-block-copy{display:block;width:100%;max-width:none;min-width:0;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-content-opening-statement-study"],[data-layout="section-content-closing-record-study"]) h2{margin:0 0 1.5rem;max-width:34ch;line-height:1.25;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-content-opening-statement-study"],[data-layout="section-content-closing-record-study"]) .content-copy{width:100%;max-width:none;line-height:1.85;margin:0;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-content-opening-statement-study"],[data-layout="section-content-closing-record-study"]) .content-copy p{margin:0 0 1.4rem;min-width:0;max-width:100%;orphans:3;widows:3}
[data-builder-block]:is([data-layout="section-content-opening-statement-study"],[data-layout="section-content-closing-record-study"]) .hero-image{width:100%;max-width:34rem;margin:0 0 1.75rem;padding:0}
[data-builder-block]:is([data-layout="section-content-opening-statement-study"],[data-layout="section-content-closing-record-study"]) .hero-image img{display:block;width:100%;height:auto;max-width:100%;object-fit:contain;margin:0;border-radius:0;box-shadow:none}
[data-builder-block][data-layout="section-content-opening-statement-study"] .builder-reading-before>p:first-child{font-size:1.3rem;line-height:1.55;max-width:55ch;padding-block-end:1.25rem;border-block-end:2px solid currentColor}
[data-builder-block][data-layout="section-content-closing-record-study"] .builder-reading-after>p:last-child{font-size:1.1rem;line-height:1.75;font-weight:600;padding-block-start:1.25rem;border-block-start:2px solid currentColor}
@container editorial-decisions (min-width:60em){
 [data-builder-block][data-layout="section-content-opening-statement-study"] .builder-block-copy:has(.builder-reading-before>p:nth-child(3):last-child):has(.builder-reading-after>p:nth-child(3):last-child){display:grid;grid-template-columns:minmax(0,5fr) minmax(0,7fr);column-gap:3rem}
 [data-builder-block][data-layout="section-content-opening-statement-study"] .builder-block-copy:has(.builder-reading-before>p:nth-child(3):last-child):has(.builder-reading-after>p:nth-child(3):last-child)>h2{grid-column:1/-1;grid-row:1}
 [data-builder-block][data-layout="section-content-opening-statement-study"] .builder-block-copy:has(.builder-reading-before>p:nth-child(3):last-child):has(.builder-reading-after>p:nth-child(3):last-child)>.content-copy,[data-builder-block][data-layout="section-content-opening-statement-study"] .builder-reading-before{display:contents}
 [data-builder-block][data-layout="section-content-opening-statement-study"] .builder-reading-before>p:first-child{grid-column:1/-1;grid-row:2;font-size:1.65rem;max-width:none;margin-block-end:2rem}
 [data-builder-block][data-layout="section-content-opening-statement-study"] .builder-reading-before>p:nth-child(2){grid-column:2;grid-row:3}
 [data-builder-block][data-layout="section-content-opening-statement-study"] .builder-reading-before>p:nth-child(3){grid-column:2;grid-row:4}
 [data-builder-block][data-layout="section-content-opening-statement-study"] .builder-block-copy:has(.builder-reading-before>p:nth-child(3):last-child):has(.builder-reading-after>p:nth-child(3):last-child)>.hero-image{grid-column:1;grid-row:3/5;align-self:center;margin:0 0 1.5rem;max-width:none}
 [data-builder-block][data-layout="section-content-opening-statement-study"] .builder-reading-after{grid-column:1/-1;grid-row:5;max-width:75ch;margin-block-start:1rem}
 [data-builder-block][data-layout="section-content-closing-record-study"] .builder-block-copy:has(.builder-reading-before>p:nth-child(3):last-child):has(.builder-reading-after>p:nth-child(3):last-child){display:grid;grid-template-columns:minmax(0,7fr) minmax(0,5fr);column-gap:3rem}
 [data-builder-block][data-layout="section-content-closing-record-study"] .builder-block-copy:has(.builder-reading-before>p:nth-child(3):last-child):has(.builder-reading-after>p:nth-child(3):last-child)>h2{grid-column:1/-1;grid-row:1}
 [data-builder-block][data-layout="section-content-closing-record-study"] .builder-block-copy:has(.builder-reading-before>p:nth-child(3):last-child):has(.builder-reading-after>p:nth-child(3):last-child)>.content-copy,[data-builder-block][data-layout="section-content-closing-record-study"] .builder-reading-after{display:contents}
 [data-builder-block][data-layout="section-content-closing-record-study"] .builder-reading-before{grid-column:1/-1;grid-row:2;max-width:75ch;margin-block-end:1rem}
 [data-builder-block][data-layout="section-content-closing-record-study"] .builder-reading-after>p:nth-child(1){grid-column:1;grid-row:3}
 [data-builder-block][data-layout="section-content-closing-record-study"] .builder-reading-after>p:nth-child(2){grid-column:1;grid-row:4;align-self:start}
 [data-builder-block][data-layout="section-content-closing-record-study"] .builder-block-copy:has(.builder-reading-before>p:nth-child(3):last-child):has(.builder-reading-after>p:nth-child(3):last-child)>.hero-image{grid-column:2;grid-row:3/5;max-width:none;margin:0 0 1.25rem;align-self:center}
 [data-builder-block][data-layout="section-content-closing-record-study"] .builder-reading-after>p:last-child{grid-column:2;grid-row:5;align-self:start;margin:0}
 [data-builder-block][data-layout="section-content-opening-statement-study"] .builder-block-copy:not(:has(>.hero-image)) .builder-reading-before>p:nth-child(n+2){grid-column:1/-1;max-width:75ch}
 [data-builder-block][data-layout="section-content-closing-record-study"] .builder-block-copy:not(:has(>.hero-image)) .builder-reading-after>p:last-child{grid-row:3/5}
}
CSS;
    }
}
