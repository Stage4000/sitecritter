<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Four visitor-facing service compositions, with editable native content. */
final class VisitorServiceEssentials
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-facts-workshop-checkin-tally"],[data-layout="section-faq-museum-visit-reference-desk"],[data-layout="section-features-library-resource-threads"],[data-layout="section-process-field-service-commissioning-ribbon"]){--vse-bg:#f1f4ee;--vse-pane:#fffef8;--vse-text:#172b35;--vse-muted:#435963;--vse-line:#7c9187;--builder-ink:var(--vse-text);background:var(--vse-bg);color:var(--vse-text);container-type:inline-size;container-name:visitor-service-essentials;padding-block:clamp(2.25rem,6vw,5.75rem)}
[data-builder-block]:is([data-layout="section-facts-workshop-checkin-tally"],[data-layout="section-faq-museum-visit-reference-desk"],[data-layout="section-features-library-resource-threads"],[data-layout="section-process-field-service-commissioning-ribbon"])[data-tone="tint"]{--vse-bg:#e4eeed;--vse-pane:#f8fffc}
[data-builder-block]:is([data-layout="section-facts-workshop-checkin-tally"],[data-layout="section-faq-museum-visit-reference-desk"],[data-layout="section-features-library-resource-threads"],[data-layout="section-process-field-service-commissioning-ribbon"])[data-tone="dark"]{--vse-bg:#152b35;--vse-pane:#203f49;--vse-text:#fbf6e7;--vse-muted:#d7e3de;--vse-line:#9bb2a5}
[data-builder-block]:is([data-layout="section-facts-workshop-checkin-tally"],[data-layout="section-faq-museum-visit-reference-desk"],[data-layout="section-features-library-resource-threads"],[data-layout="section-process-field-service-commissioning-ribbon"])>.shell{max-width:72rem;margin-inline:auto;padding-inline:clamp(1rem,4vw,3rem)}
[data-builder-block]:is([data-layout="section-facts-workshop-checkin-tally"],[data-layout="section-faq-museum-visit-reference-desk"],[data-layout="section-features-library-resource-threads"],[data-layout="section-process-field-service-commissioning-ribbon"]) h2{font-size:clamp(1.75rem,4.2vw,3.75rem);line-height:1.08;letter-spacing:-.04em;max-width:24ch;margin:0 0 1.5rem;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-facts-workshop-checkin-tally"],[data-layout="section-faq-museum-visit-reference-desk"],[data-layout="section-features-library-resource-threads"],[data-layout="section-process-field-service-commissioning-ribbon"]) :is(p,li,strong,span,summary,.content-copy){overflow-wrap:anywhere}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list.row{grid-template-columns:minmax(0,1fr);gap:0;border-block:1px solid var(--vse-line)}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list>li{padding:1rem;border:0;border-radius:0;border-block-end:1px solid var(--vse-line);color:inherit;background:transparent}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list>li:last-child{border-block-end:0}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list>li:first-child{padding:1.5rem;background:var(--vse-pane);border-inline-start:.35rem solid var(--accent)}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list li strong{font-size:clamp(1.25rem,2.8vw,2.1rem)}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list li span{color:var(--vse-muted)}
[data-builder-block][data-layout="section-faq-museum-visit-reference-desk"] .builder-faq-entries.row{gap:0;border-block-start:1px solid var(--vse-line)}
[data-builder-block][data-layout="section-faq-museum-visit-reference-desk"] .builder-faq-entries>details{display:grid;min-width:0;max-width:100%;padding:.75rem 0;border:0;border-block-end:1px solid var(--vse-line);border-radius:0;background:transparent}
[data-builder-block][data-layout="section-faq-museum-visit-reference-desk"] .builder-faq-entries>details>summary{min-height:44px;min-width:0;padding:.65rem .8rem;color:var(--vse-text);line-height:1.35;font-weight:750}
[data-builder-block][data-layout="section-faq-museum-visit-reference-desk"] summary:focus-visible{outline:3px solid var(--vse-text);outline-offset:3px}
[data-builder-block][data-layout="section-faq-museum-visit-reference-desk"] .builder-faq-entries>details>.content-copy{min-width:0;margin:0;padding:1rem;background:var(--vse-pane);color:var(--vse-text);max-width:none}
[data-builder-block][data-layout="section-features-library-resource-threads"] .feature-list.row{grid-template-columns:minmax(0,1fr);gap:1.5rem;border-block-start:1px solid var(--vse-line);padding-block-start:1.5rem;list-style:none}
[data-builder-block][data-layout="section-features-library-resource-threads"] .feature-list>li{min-width:0;padding:.4rem 0 .65rem 1rem;border:0;border-inline-start:.3rem solid var(--accent);border-radius:0;background:transparent;color:var(--vse-text)}
[data-builder-block][data-layout="section-features-library-resource-threads"] .feature-list>li strong{display:block;margin-block-end:.6rem;font-size:clamp(1.1rem,2vw,1.4rem)}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-structured-list.row{grid-template-columns:minmax(0,1fr);gap:1.35rem;margin:0;padding-inline-start:.7rem;border-inline-start:3px solid var(--vse-line)}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-structured-list>.builder-entry{min-width:0;width:auto;max-width:100%;margin:0;padding:0;border:1px solid var(--vse-line);border-radius:0;background:var(--vse-pane);color:var(--vse-text);box-shadow:none;overflow:visible}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-entry-copy{min-width:0;padding:1rem 1.15rem}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-entry-copy h3{font-size:clamp(1.05rem,2vw,1.45rem);overflow-wrap:anywhere}
@container visitor-service-essentials (min-width:52em){
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list.row{grid-template-columns:minmax(0,5fr) minmax(0,7fr)}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list>li:first-child{grid-row:1/span 12;border-block-end:0}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list>li:not(:first-child){grid-column:2;padding-inline:2rem}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list>li:only-child{grid-column:1/-1}
[data-builder-block][data-layout="section-faq-museum-visit-reference-desk"] .builder-faq-entries>details[open]{grid-template-columns:minmax(0,5fr) minmax(0,7fr);gap:1.3rem}
[data-builder-block][data-layout="section-features-library-resource-threads"] .feature-list.row{grid-template-columns:repeat(3,minmax(0,1fr));gap:2rem}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-structured-list.row{grid-template-columns:repeat(2,minmax(0,1fr));padding-inline-start:0;border-inline-start:0;gap:1.5rem 5rem;position:relative}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-structured-list.row::after{content:"";position:absolute;pointer-events:none;inset-block:0;inset-inline-start:50%;width:2px;background:var(--vse-line)}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-structured-list>.builder-entry:nth-child(odd){grid-column:1}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-structured-list>.builder-entry:nth-child(even){grid-column:2}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-structured-list>.builder-entry:last-child:nth-child(odd){max-width:100%}
}
@container visitor-service-essentials (max-width:24em){
[data-builder-block]:is([data-layout="section-facts-workshop-checkin-tally"],[data-layout="section-faq-museum-visit-reference-desk"],[data-layout="section-features-library-resource-threads"],[data-layout="section-process-field-service-commissioning-ribbon"])>.shell{padding-inline:max(12px,4cqi)}
[data-builder-block]:is([data-layout="section-facts-workshop-checkin-tally"],[data-layout="section-faq-museum-visit-reference-desk"],[data-layout="section-features-library-resource-threads"],[data-layout="section-process-field-service-commissioning-ribbon"]) h2{font-size:max(1rem,7cqi);max-width:none}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list>li{padding-inline:max(10px,4cqi)}
[data-builder-block][data-layout="section-facts-workshop-checkin-tally"] .builder-fact-list li strong{font-size:max(1rem,5cqi)}
[data-builder-block][data-layout="section-faq-museum-visit-reference-desk"] .builder-faq-entries>details>.content-copy{padding-inline:max(10px,4cqi)}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-entry-copy{padding-inline:max(12px,4cqi)}
[data-builder-block][data-layout="section-process-field-service-commissioning-ribbon"] .builder-entry-copy h3{font-size:max(1rem,4.5cqi)}
}
CSS;
    }
}
