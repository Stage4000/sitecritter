<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Explanatory reference bands, field legends and an authored position statement. */
final class FactsFeaturesCoverage
{
 public static function css(): string
 {
 return <<<'CSS'
[data-builder-block]:is([data-layout="section-facts-enquiry-reference-band"],[data-layout="section-facts-project-field-records"],[data-layout="section-features-visit-position-statement"]){container-type:inline-size;--coverage-paper:#fff}
[data-builder-block]:is([data-layout="section-facts-enquiry-reference-band"],[data-layout="section-facts-project-field-records"],[data-layout="section-features-visit-position-statement"])[data-tone="tint"]{--coverage-paper:#edf5fa}
[data-builder-block]:is([data-layout="section-facts-enquiry-reference-band"],[data-layout="section-facts-project-field-records"],[data-layout="section-features-visit-position-statement"])[data-tone="dark"]{--coverage-paper:#152a36}
[data-builder-block]:is([data-layout="section-facts-enquiry-reference-band"],[data-layout="section-facts-project-field-records"],[data-layout="section-features-visit-position-statement"])>.shell{max-width:72rem;margin-inline:auto;padding-inline:1.25rem}
[data-builder-block]:is([data-layout="section-facts-enquiry-reference-band"],[data-layout="section-facts-project-field-records"],[data-layout="section-features-visit-position-statement"]) h2{max-width:42ch;font-size:clamp(1.3rem,2.7vw,1.9rem);line-height:1.3;margin:0 0 1.75rem;overflow-wrap:normal}
.builder-facts:is([data-layout="section-facts-enquiry-reference-band"],[data-layout="section-facts-project-field-records"])>.shell>.builder-fact-list{display:block;list-style:none;margin:0;padding:0;min-width:0}
.builder-facts:is([data-layout="section-facts-enquiry-reference-band"],[data-layout="section-facts-project-field-records"]) .builder-fact-list>li{display:block;width:100%;max-width:100%;min-width:0;margin:0;padding:0;border:0;border-radius:0}
.builder-facts:is([data-layout="section-facts-enquiry-reference-band"],[data-layout="section-facts-project-field-records"]) .builder-fact-list strong{display:block;min-width:0;max-width:100%;margin:0;font-size:1rem;line-height:1.5;font-weight:650;overflow-wrap:normal;word-break:normal}
.builder-facts:is([data-layout="section-facts-enquiry-reference-band"],[data-layout="section-facts-project-field-records"]) .builder-fact-list span{display:block;min-width:0;max-width:100%;margin:0;font-size:1.15rem;line-height:1.75;overflow-wrap:normal;word-break:normal}
/* Terms occupy one quiet masthead; complete explanations share the larger reading band. */
.builder-facts[data-layout="section-facts-enquiry-reference-band"] .builder-fact-list>li{padding-block-end:1.5rem}
.builder-facts[data-layout="section-facts-enquiry-reference-band"] .builder-fact-list strong{padding-block:.65rem;border-block:1px solid currentColor}
.builder-facts[data-layout="section-facts-enquiry-reference-band"] .builder-fact-list span{padding-block-start:1.2rem;max-width:48ch}
@supports(grid-template-rows:subgrid){@container(min-width:60em){
.builder-facts[data-layout="section-facts-enquiry-reference-band"]>.shell>.builder-fact-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,18rem),1fr));gap:0;border-block-end:1px solid currentColor}
.builder-facts[data-layout="section-facts-enquiry-reference-band"] .builder-fact-list>li{display:grid;grid-template-rows:subgrid;grid-row:span 2;padding:0 0 1.75rem}
.builder-facts[data-layout="section-facts-enquiry-reference-band"] .builder-fact-list strong{grid-row:1;padding:.75rem 1.25rem}
.builder-facts[data-layout="section-facts-enquiry-reference-band"] .builder-fact-list span{grid-row:2;padding:1.5rem 1.25rem 0}
}}
[data-builder-block][data-layout="section-facts-project-field-records"]>.shell{max-width:67.5rem}
/* The renderer emits the value in strong and the label in span. Let the
   label interrupt the rule, then lead with the owner's actual value. */
.builder-facts[data-layout="section-facts-project-field-records"]>.shell>.builder-fact-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,17rem),1fr));gap:2.25rem 1.5rem;padding-block-start:1rem}
.builder-facts[data-layout="section-facts-project-field-records"] .builder-fact-list>li{display:grid;align-content:start;grid-template-columns:minmax(0,1fr);gap:.65rem;padding:0 clamp(.875rem,2.4cqi,1.65rem) 1.45rem;border:1px solid currentColor}
.builder-facts[data-layout="section-facts-project-field-records"] .builder-fact-list span{grid-row:1;justify-self:start;max-width:100%;font-size:.925rem;line-height:1.45;font-weight:650;letter-spacing:.015em;padding-inline:.5rem;margin:-.75em 0 0 -.5rem;background:var(--coverage-paper);overflow-wrap:anywhere}
.builder-facts[data-layout="section-facts-project-field-records"] .builder-fact-list strong{grid-row:2;max-width:50ch;font-size:clamp(1.1rem,1.85cqi,1.4rem);font-weight:600;line-height:1.42;text-wrap:pretty;overflow-wrap:anywhere}
/* A full-width position statement is read before the compact supporting brief. */
[data-builder-block][data-layout="section-features-visit-position-statement"] h2{font-size:1rem;font-weight:600;max-width:none;padding-block-end:1rem;border-block-end:1px solid currentColor}
[data-builder-block][data-layout="section-features-visit-position-statement"]>.shell>.feature-list{display:flex;flex-wrap:wrap;gap:1.5rem 2rem;list-style:none;margin:0;padding:0;min-width:0;border-block-end:1px solid currentColor;padding-block-end:1.75rem}
[data-builder-block][data-layout="section-features-visit-position-statement"] .feature-list>li{flex:1 1 16rem;width:auto;max-width:100%;min-width:0;margin:0;padding:0;border:0;line-height:1.8;font-size:1rem;overflow-wrap:normal;word-break:normal}
[data-builder-block][data-layout="section-features-visit-position-statement"] .feature-list>li:first-child{flex:1 0 100%;font-size:clamp(1.4rem,3vw,2.2rem);font-weight:550;line-height:1.45;padding-block:0 1.25rem;max-width:100%;text-wrap:pretty}
[data-builder-block][data-layout="section-features-visit-position-statement"] .feature-list>li:not(:first-child){border-inline-start:2px solid currentColor;padding-inline-start:1rem}
@container(max-width:22em){
.builder-facts[data-layout="section-facts-project-field-records"] .builder-fact-list>li{padding-inline:.7rem;padding-bottom:1rem}
.builder-facts[data-layout="section-facts-project-field-records"] .builder-fact-list span{font-size:.85rem}
.builder-facts[data-layout="section-facts-project-field-records"] .builder-fact-list strong{font-size:1rem}
[data-builder-block][data-layout="section-features-visit-position-statement"] .feature-list>li:first-child{font-size:1.25rem}
}
@container(max-width:15em){
[data-builder-block]:is([data-layout="section-facts-enquiry-reference-band"],[data-layout="section-facts-project-field-records"],[data-layout="section-features-visit-position-statement"]) h2{font-size:1rem}
.builder-facts[data-layout="section-facts-enquiry-reference-band"] .builder-fact-list span{font-size:1rem}
[data-builder-block][data-layout="section-features-visit-position-statement"] .feature-list>li:first-child{font-size:1rem}
[data-builder-block][data-layout="section-features-visit-position-statement"] .feature-list>li:not(:first-child){padding-inline-start:.5rem}
}
CSS;
 }
}
