<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Four tailored service-readiness compositions sharing native Builder content. */
final class ServicePreflightEditions
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-cards-repair-coop-help-roster"],[data-layout="section-faq-equipment-loan-fit-screen"],[data-layout="section-features-shared-kitchen-preparation-plates"],[data-layout="section-process-archive-reading-room-slip"]){--pf-paper:#f5f2ea;--pf-face:#fffef7;--pf-ink:#202c2b;--pf-mark:#3f5e57;--pf-pass:#dcebe2;--pf-invert:#fffdf3;--builder-ink:var(--pf-ink);background:var(--pf-paper);color:var(--pf-ink);container:service-preflight/inline-size;padding-block:clamp(2.5rem,6vw,6rem)}
[data-builder-block][data-layout="section-faq-equipment-loan-fit-screen"]{--pf-paper:#f0f0fa;--pf-ink:#252741;--pf-mark:#4e4978;--pf-pass:#e5e3f4}
[data-builder-block][data-layout="section-process-archive-reading-room-slip"]{--pf-paper:#f7eee3;--pf-ink:#342c2a;--pf-mark:#695040;--pf-pass:#f4e1c9}
[data-builder-block]:is([data-layout="section-cards-repair-coop-help-roster"],[data-layout="section-faq-equipment-loan-fit-screen"],[data-layout="section-features-shared-kitchen-preparation-plates"],[data-layout="section-process-archive-reading-room-slip"])[data-tone="tint"]{--pf-paper:#eaf1f4;--pf-face:#f7fcff;--pf-ink:#223741;--pf-mark:#36586a;--pf-pass:#cddfe7}
[data-builder-block]:is([data-layout="section-cards-repair-coop-help-roster"],[data-layout="section-faq-equipment-loan-fit-screen"],[data-layout="section-features-shared-kitchen-preparation-plates"],[data-layout="section-process-archive-reading-room-slip"])[data-tone="dark"]{--pf-paper:#1f2629;--pf-face:#273437;--pf-ink:#fcf7ed;--pf-mark:#c2dfd2;--pf-pass:#334a45;--pf-invert:#172924}
[data-builder-block]:is([data-layout="section-cards-repair-coop-help-roster"],[data-layout="section-faq-equipment-loan-fit-screen"],[data-layout="section-features-shared-kitchen-preparation-plates"],[data-layout="section-process-archive-reading-room-slip"])>.shell{max-width:72rem;margin-inline:auto;padding-inline:clamp(12px,4cqi,48px)}
[data-builder-block]:is([data-layout="section-cards-repair-coop-help-roster"],[data-layout="section-faq-equipment-loan-fit-screen"],[data-layout="section-features-shared-kitchen-preparation-plates"],[data-layout="section-process-archive-reading-room-slip"]) h2{color:inherit;font-size:clamp(1.6rem,5.1cqi,4.2rem);line-height:1.06;font-weight:760;letter-spacing:-.04em;margin:0 0 clamp(1.3rem,3.5cqi,2.9rem)}
[data-builder-block]:is([data-layout="section-cards-repair-coop-help-roster"],[data-layout="section-faq-equipment-loan-fit-screen"],[data-layout="section-features-shared-kitchen-preparation-plates"],[data-layout="section-process-archive-reading-room-slip"]) :is(h2,h3,summary,strong,span,p,li,a,.content-copy){min-width:0;overflow-wrap:anywhere}
[data-builder-block][data-layout="section-cards-repair-coop-help-roster"] .builder-structured-list.row{grid-template-columns:minmax(0,1fr);gap:0;margin:0;border-block:2px solid var(--pf-mark)}
[data-builder-block][data-layout="section-cards-repair-coop-help-roster"] .builder-entry{width:auto;max-width:none;padding:0;border:0;border-radius:0;background:none;color:inherit;box-shadow:none}
[data-builder-block][data-layout="section-cards-repair-coop-help-roster"] .builder-entry+.builder-entry{border-block-start:1px solid var(--pf-mark)}
[data-builder-block][data-layout="section-cards-repair-coop-help-roster"] .builder-entry .builder-entry-copy{display:grid;grid-template-columns:minmax(0,1fr);gap:.65rem;padding:clamp(12px,2.5cqi,28px) 0}
[data-builder-block][data-layout="section-cards-repair-coop-help-roster"] .builder-entry :is(h3,.content-copy){margin:0;max-width:none;color:inherit}
[data-builder-block][data-layout="section-cards-repair-coop-help-roster"] .builder-entry .builder-entry-action{align-self:start;justify-self:start;box-sizing:border-box;display:inline-flex;min-height:44px;margin:0;padding:.55em .85em;border:1px solid var(--pf-mark);border-radius:0;background:var(--pf-pass);color:var(--pf-ink);white-space:normal}
[data-builder-block][data-layout="section-cards-repair-coop-help-roster"] .builder-entry-action:focus-visible,[data-builder-block][data-layout="section-faq-equipment-loan-fit-screen"] summary:focus-visible{outline:3px solid currentColor;outline-offset:4px}
[data-builder-block][data-layout="section-cards-repair-coop-help-roster"] .builder-entry-image{max-width:100%;height:auto;object-fit:contain}
[data-builder-block][data-layout="section-faq-equipment-loan-fit-screen"] .builder-faq-entries.row{grid-template-columns:minmax(0,1fr);gap:clamp(.8rem,2.8cqi,1.8rem);margin-inline:0}
[data-builder-block][data-layout="section-faq-equipment-loan-fit-screen"] .builder-faq-entries>details{margin:0;width:100%;min-width:0;padding:clamp(9px,3cqi,26px);border:1px solid var(--pf-mark);border-radius:0;background:var(--pf-face);color:inherit}
[data-builder-block][data-layout="section-faq-equipment-loan-fit-screen"] .builder-faq-entries>details:first-child{grid-column:1/-1;background:var(--pf-mark);color:var(--pf-invert)}
[data-builder-block][data-layout="section-faq-equipment-loan-fit-screen"] .builder-faq-entries>details:first-child summary{font-weight:780;font-size:clamp(1.12rem,3.5cqi,2rem)}
[data-builder-block][data-layout="section-faq-equipment-loan-fit-screen"] .builder-faq-entries summary{min-height:44px;color:inherit;font-weight:730}
[data-builder-block][data-layout="section-faq-equipment-loan-fit-screen"] .builder-faq-entries>details>.content-copy{font-size:calc(.74rem + .42cqi);margin:.45rem 0 0;padding:.6rem 0 0;border-block-start:1px solid currentColor;color:inherit;max-width:65ch}
[data-builder-block][data-layout="section-features-shared-kitchen-preparation-plates"] h2{font-family:var(--sc-text-heading-family,Georgia,serif);font-weight:var(--sc-text-heading-weight,400);text-align:center;text-wrap:balance}
[data-builder-block][data-layout="section-features-shared-kitchen-preparation-plates"] .feature-list.row{counter-reset:plate;margin-inline:0;list-style:none;grid-template-columns:minmax(0,1fr);gap:0;padding:0;border-block:1px solid var(--pf-mark);color:inherit}
[data-builder-block][data-layout="section-features-shared-kitchen-preparation-plates"] .feature-list>li{counter-increment:plate;margin:0;width:auto;max-width:none;padding:clamp(1.25rem,3.2cqi,2.5rem);border:0;border-radius:0;background:transparent;color:inherit;text-align:center;font-size:var(--sc-text-body-size,clamp(1rem,1.5cqi,1.2rem));text-wrap:pretty}
[data-builder-block][data-layout="section-features-shared-kitchen-preparation-plates"] .feature-list>li+li{border-block-start:1px solid var(--pf-mark)}
[data-builder-block][data-layout="section-features-shared-kitchen-preparation-plates"] .feature-list>li::before{content:counter(plate,decimal-leading-zero) / "";display:block;width:fit-content;margin:0 auto .7rem;padding:0 1.6rem .4rem;border-block-end:1px solid var(--pf-mark);color:var(--pf-mark);font:italic 1.75rem/1.1 var(--sc-text-heading-family,Georgia,serif)}
[data-builder-block][data-layout="section-features-shared-kitchen-preparation-plates"] .feature-list>li:last-child:nth-child(odd){grid-column:1/-1;background:var(--pf-pass)}
[data-builder-block][data-layout="section-process-archive-reading-room-slip"] .builder-structured-list.row{grid-template-columns:minmax(0,1fr);gap:0;margin:0;border-block:2px double var(--pf-mark);padding:0}
[data-builder-block][data-layout="section-process-archive-reading-room-slip"] .builder-structured-list>.builder-entry{padding:clamp(10px,2.2cqi,26px) 0;margin:0;width:auto;max-width:none;border:0;border-block-end:1px dashed var(--pf-mark);border-radius:0;background:none;box-shadow:none;color:inherit}
[data-builder-block][data-layout="section-process-archive-reading-room-slip"] .builder-structured-list>.builder-entry:last-child{border-block-end:0}
[data-builder-block][data-layout="section-process-archive-reading-room-slip"] .builder-entry-copy{min-width:0;margin:0;padding:0}
[data-builder-block][data-layout="section-process-archive-reading-room-slip"] .builder-entry-copy :is(h3,.content-copy){margin:0;color:inherit;max-width:none}
[data-builder-block][data-layout="section-process-archive-reading-room-slip"] .builder-entry-copy h3{font-weight:760;margin-block-end:.5rem}
@container service-preflight (min-width:49em){
 [data-builder-block][data-layout="section-cards-repair-coop-help-roster"] .builder-entry .builder-entry-copy{grid-template-columns:minmax(0,2fr) minmax(0,4fr) minmax(0,2fr);gap:1.4rem;align-items:start}
 [data-builder-block][data-layout="section-cards-repair-coop-help-roster"] .builder-entry .builder-entry-action{justify-self:end;text-align:center;justify-content:center}
 [data-builder-block][data-layout="section-faq-equipment-loan-fit-screen"] .builder-faq-entries.row{grid-template-columns:repeat(2,minmax(0,1fr))}
 [data-builder-block][data-layout="section-features-shared-kitchen-preparation-plates"] .feature-list.row{grid-template-columns:repeat(2,minmax(0,1fr))}
 [data-builder-block][data-layout="section-features-shared-kitchen-preparation-plates"] .feature-list>li:nth-child(2){border-block-start:0}
 [data-builder-block][data-layout="section-features-shared-kitchen-preparation-plates"] .feature-list>li:nth-child(even){border-inline-start:1px solid var(--pf-mark)}
 [data-builder-block][data-layout="section-features-shared-kitchen-preparation-plates"] .feature-list>li:last-child:nth-child(odd){padding-inline:clamp(1.25rem,14cqi,11rem)}
 [data-builder-block][data-layout="section-process-archive-reading-room-slip"] .builder-entry-copy{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,5fr);gap:1.5rem}
 [data-builder-block][data-layout="section-process-archive-reading-room-slip"] .builder-entry-copy h3{margin:0}
}
CSS;
    }
}
