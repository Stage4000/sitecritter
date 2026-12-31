<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Screened prose and contact hierarchies; no new fields or synthetic controls. */
final class ReadingAndActionExpansion
{
    public static function css(): string
    {
        return <<<'CSS'
/* Three retained field relationships after global catalog deduplication. */
[data-builder-block]:is([data-layout="section-content-project-note"],[data-layout="section-cta-programme-signature"],[data-layout="section-cta-workshop-start"]) > .shell.row{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin-inline:auto;margin-block:0;padding-inline:1.25rem}
[data-builder-block]:is([data-layout="section-content-project-note"],[data-layout="section-cta-programme-signature"],[data-layout="section-cta-workshop-start"]) > .shell.row > *:not(.builder-cta-button){width:100%;max-width:100%;min-width:0;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-cta-programme-signature"],[data-layout="section-cta-workshop-start"]) .builder-block-copy{display:contents}
[data-builder-block]:is([data-layout="section-content-project-note"],[data-layout="section-cta-programme-signature"],[data-layout="section-cta-workshop-start"]) h2{margin:0;font-size:clamp(1.75rem,3vw,2.65rem);line-height:1.2;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-content-project-note"],[data-layout="section-cta-programme-signature"],[data-layout="section-cta-workshop-start"]) .content-copy{max-width:none;margin:0;line-height:1.8;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-content-project-note"]) .hero-image{min-width:0;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-content-project-note"]) .hero-image img{display:block;width:100%;max-width:none;height:auto;margin:0;border-radius:.35rem;box-shadow:none}
.builder-cta:is([data-layout="section-cta-programme-signature"],[data-layout="section-cta-workshop-start"]) .builder-cta-button{display:inline-flex;align-items:center;justify-content:center;justify-self:start;width:auto;min-height:44px;max-width:100%;box-sizing:border-box;margin:0;padding:.85rem 1.2rem;line-height:1.45;white-space:normal;overflow-wrap:anywhere;text-align:center}
.builder-cta:is([data-layout="section-cta-programme-signature"],[data-layout="section-cta-workshop-start"]) .builder-cta-button:focus-visible{outline:3px solid var(--builder-ink,currentColor);outline-offset:4px}

[data-builder-block][data-layout="section-content-project-note"]{container:project-note/inline-size}
[data-builder-block][data-layout="section-content-project-note"][data-tone="tint"]{background:#f2eadc;color:#19293e}
[data-builder-block][data-layout="section-content-project-note"] > .shell.row{max-width:69rem;padding-inline:min(1.25rem,5cqi);align-items:center}
[data-builder-block][data-layout="section-content-project-note"] .builder-block-copy{display:block;min-width:0}
[data-builder-block][data-layout="section-content-project-note"] h2{font-family:var(--sc-text-heading-family,Georgia,serif);font-weight:400;letter-spacing:-.04em;line-height:1.08;text-wrap:balance;font-size:var(--sc-text-heading-size,clamp(1.4rem,1.1rem + 2.6cqi,3.8rem))}
[data-builder-block][data-layout="section-content-project-note"] h2::after{content:"";display:block;width:2.2em;border-bottom:3px double currentColor;margin-block: .55em}
[data-builder-block][data-layout="section-content-project-note"] .content-copy{line-height:1.78;max-width:58ch}
[data-builder-block][data-layout="section-content-project-note"] > .shell.row > .hero-image{max-width:42rem;justify-self:center}
[data-builder-block][data-layout="section-content-project-note"] .hero-image img{width:100%;height:auto;max-height:32rem;object-fit:cover;border-radius:0}
@container project-note (min-width:48rem){
[data-builder-block][data-layout="section-content-project-note"] > .shell.row:has(> .hero-image){grid-template-columns:minmax(0,5fr) minmax(0,7fr);gap:clamp(2rem,4cqi,4rem)}
[data-builder-block][data-layout="section-content-project-note"] .hero-image img{aspect-ratio:5/4}
}


.builder-cta[data-layout="section-cta-programme-signature"] > .shell.row{max-width:64rem;border-block-start:2px solid currentColor;padding-block-start:1.75rem}
.builder-cta[data-layout="section-cta-programme-signature"] .content-copy{order:0;font-size:clamp(1.2rem,2.4vw,1.65rem);line-height:1.6;color:var(--builder-ink)}
.builder-cta[data-layout="section-cta-programme-signature"] h2{order:1;padding-inline-start:.85rem;border-inline-start:3px solid currentColor;font-size:1.05rem;line-height:1.5}
.builder-cta[data-layout="section-cta-programme-signature"] .builder-cta-button{order:2}
@media (min-width:768px){
 .builder-cta[data-layout="section-cta-programme-signature"] > .shell.row{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}
 .builder-cta[data-layout="section-cta-programme-signature"] .content-copy{grid-column:1/-1;grid-row:1}
 .builder-cta[data-layout="section-cta-programme-signature"] h2{grid-column:1;grid-row:2;align-self:center}
 .builder-cta[data-layout="section-cta-programme-signature"] .builder-cta-button{grid-column:2;grid-row:2;justify-self:end}
}

.builder-cta[data-layout="section-cta-workshop-start"] > .shell.row{max-width:64rem}
.builder-cta[data-layout="section-cta-workshop-start"] h2{order:0;max-width:30ch}
.builder-cta[data-layout="section-cta-workshop-start"] .builder-cta-button{order:1;justify-self:stretch;width:100%;min-height:56px;border-radius:0;padding:1.1rem}
.builder-cta[data-layout="section-cta-workshop-start"] .content-copy{order:2;max-width:78ch;font-size:1rem}

CSS;
    }
}
