<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Four separate editorial compositions for community organizations. */
final class CommunityEditions
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-faq-school-admissions-drawer"],[data-layout="section-process-repair-cafe-workbench"],[data-layout="section-facts-community-stage-callcard"],[data-layout="section-features-garden-shared-bed-plan"]){--ce-bg:#f7f2e7;--ce-panel:#fffaf0;--ce-ink:#20342f;--ce-muted:#3f564d;--ce-line:#657d6e;--ce-wash:#e2eadd;--builder-ink:var(--ce-ink);background:var(--ce-bg);color:var(--ce-ink);container:community-editions / inline-size;padding-block:clamp(2.5rem,6vw,6.25rem)}
[data-builder-block]:is([data-layout="section-faq-school-admissions-drawer"],[data-layout="section-process-repair-cafe-workbench"],[data-layout="section-facts-community-stage-callcard"],[data-layout="section-features-garden-shared-bed-plan"])[data-tone="tint"]{--ce-bg:#ece9f3;--ce-panel:#fffaff;--ce-ink:#302c46;--ce-muted:#514a6a;--ce-line:#79718e;--ce-wash:#e2dcef}
[data-builder-block]:is([data-layout="section-faq-school-admissions-drawer"],[data-layout="section-process-repair-cafe-workbench"],[data-layout="section-facts-community-stage-callcard"],[data-layout="section-features-garden-shared-bed-plan"])[data-tone="dark"]{--ce-bg:#1a2e2c;--ce-panel:#253d37;--ce-ink:#fffbeb;--ce-muted:#d5e7dc;--ce-line:#99b4a4;--ce-wash:#304d44}
[data-builder-block]:is([data-layout="section-faq-school-admissions-drawer"],[data-layout="section-process-repair-cafe-workbench"],[data-layout="section-facts-community-stage-callcard"],[data-layout="section-features-garden-shared-bed-plan"])>.shell{max-width:69rem;margin-inline:auto;padding-inline:clamp(.85rem,4vw,3rem)}
[data-builder-block]:is([data-layout="section-faq-school-admissions-drawer"],[data-layout="section-process-repair-cafe-workbench"],[data-layout="section-facts-community-stage-callcard"],[data-layout="section-features-garden-shared-bed-plan"]) h2{color:inherit;font-weight:790;line-height:1.06;letter-spacing:-.045em;font-size:clamp(1.55rem,5cqi,4.3rem);margin:0 0 clamp(1.2rem,4cqi,2.7rem)}
[data-builder-block]:is([data-layout="section-faq-school-admissions-drawer"],[data-layout="section-process-repair-cafe-workbench"],[data-layout="section-facts-community-stage-callcard"],[data-layout="section-features-garden-shared-bed-plan"]) :is(h2,h3,p,span,strong,summary,li,.content-copy){min-width:0;overflow-wrap:anywhere}
[data-builder-block][data-layout="section-faq-school-admissions-drawer"] .builder-faq-entries.row{max-width:61rem;gap:.75rem;margin-inline:auto}
[data-builder-block][data-layout="section-faq-school-admissions-drawer"] .builder-faq-entries>details{margin:0;min-width:0;width:100%;border:1px solid var(--ce-line);border-inline-start:clamp(.35rem,2cqi,1rem) solid var(--ce-line);border-radius:0 .8rem .8rem 0;background:var(--ce-panel);color:inherit;padding:0}
[data-builder-block][data-layout="section-faq-school-admissions-drawer"] .builder-faq-entries>details[open]{border-inline-start-color:var(--ce-ink)}
[data-builder-block][data-layout="section-faq-school-admissions-drawer"] .builder-faq-entries summary{min-height:44px;padding:clamp(.7rem,2cqi,1.2rem) clamp(.75rem,3cqi,2rem);color:inherit;font-weight:780;font-size:clamp(1rem,2.7cqi,1.35rem)}
[data-builder-block][data-layout="section-faq-school-admissions-drawer"] .builder-faq-entries summary:focus-visible{outline:3px solid var(--ce-ink);outline-offset:3px}
[data-builder-block][data-layout="section-faq-school-admissions-drawer"] .builder-faq-entries>details>.content-copy{box-sizing:border-box;color:inherit;max-width:62ch;background:var(--ce-wash);margin:0 clamp(.5rem,3cqi,1.5rem) 1rem;padding:clamp(.7rem,3cqi,1.55rem);border-radius:.15rem .15rem .55rem .55rem}
[data-builder-block][data-layout="section-process-repair-cafe-workbench"] h2{border-block-end:.25rem solid var(--ce-line);padding-block-end:1rem}
[data-builder-block][data-layout="section-process-repair-cafe-workbench"] .builder-structured-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;margin:0;padding:0}
[data-builder-block][data-layout="section-process-repair-cafe-workbench"][data-tone="light"]{--ce-bg:#faf9f6;--ce-ink:#182935;--ce-line:#78878f;--ce-panel:#fff}
[data-builder-block][data-layout="section-process-repair-cafe-workbench"] .builder-structured-list>.builder-entry{width:auto;max-width:none;margin:0;display:grid;grid-template-columns:minmax(0,1fr);align-content:start;gap:.65rem;padding:1.2rem;border:1px solid var(--ce-line);border-radius:0;background:none;color:inherit;box-shadow:none}
[data-builder-block][data-layout="section-process-repair-cafe-workbench"] .builder-structured-list>.builder-entry::before{display:flex;align-items:center;justify-content:center;width:2.5rem;height:2.5rem;margin:0;font-variant-numeric:tabular-nums;line-height:1;border:1px solid currentColor;border-radius:50%;font-size:1rem}
[data-builder-block][data-layout="section-process-repair-cafe-workbench"] .builder-entry-copy{padding:0;min-width:0;overflow-wrap:anywhere}
[data-builder-block][data-layout="section-process-repair-cafe-workbench"] .builder-entry-copy :is(h3,p){color:inherit}
[data-builder-block][data-layout="section-process-repair-cafe-workbench"] .builder-structured-list>.builder-entry:last-child{grid-column:1/-1;border-inline-start:.3rem solid var(--accent);background:var(--ce-panel)}
[data-builder-block][data-layout="section-facts-community-stage-callcard"]>.shell{border-block:1px solid var(--ce-line);padding-block:clamp(1rem,3cqi,2.5rem)}
[data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list.row{grid-template-columns:minmax(0,1fr);margin:0;gap:0}
[data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list>li{display:grid;grid-template-columns:minmax(0,1fr);gap:.3rem 1rem;width:auto;margin:0;padding:.8rem clamp(.6rem,2cqi,1.2rem);border:0;border-block-start:1px solid var(--ce-line);border-radius:0;background:none;color:inherit}
[data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list>li :is(span,strong){display:block;color:inherit}
[data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list>li span{color:var(--ce-muted)}
[data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list>li strong{font-size:clamp(1.03rem,2.5cqi,1.4rem);line-height:1.33}
[data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list>li span{margin-block-start:0;font-weight:700}
[data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list>li:last-child{background:var(--ce-ink);color:var(--ce-bg);padding-block:1rem}
[data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list>li:last-child span{color:inherit}
[data-builder-block][data-layout="section-features-garden-shared-bed-plan"] .feature-list.row{list-style:none;grid-template-columns:minmax(0,1fr);gap:.55rem;margin-inline:0;border-block:1px solid var(--ce-line);padding:.7rem 0}
[data-builder-block][data-layout="section-features-garden-shared-bed-plan"] .feature-list>li{width:auto;margin:0;padding:clamp(.85rem,3cqi,2rem);background:var(--ce-wash);color:inherit;border:0;border-inline-start:3px solid var(--ce-line);border-radius:0}
[data-builder-block][data-layout="section-features-garden-shared-bed-plan"] .feature-list>li strong{display:block;color:inherit;font-size:clamp(1.1rem,2.7cqi,1.55rem);margin-block-end:.55rem}
@container community-editions (min-width:44em){
 [data-builder-block][data-layout="section-process-repair-cafe-workbench"] .builder-structured-list.row{grid-template-columns:repeat(3,minmax(0,1fr))}
 [data-builder-block][data-layout="section-process-repair-cafe-workbench"] .builder-structured-list>.builder-entry:last-child{grid-template-columns:auto minmax(0,1fr);align-items:center;gap:1.25rem}
 [data-builder-block][data-layout="section-process-repair-cafe-workbench"] .builder-structured-list>.builder-entry:last-child p{max-width:70ch}
 [data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list>li:not(:last-child){grid-template-columns:minmax(0,1fr) minmax(0,3fr)}
 [data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list>li:not(:last-child) span{grid-area:1/1}
 [data-builder-block][data-layout="section-facts-community-stage-callcard"] .builder-fact-list>li:not(:last-child) strong{grid-area:1/2}
 [data-builder-block][data-layout="section-features-garden-shared-bed-plan"] .feature-list.row{grid-template-columns:repeat(2,minmax(0,1fr));gap:.6rem clamp(1.6rem,8cqi,5.5rem);position:relative}
 [data-builder-block][data-layout="section-features-garden-shared-bed-plan"] .feature-list.row::after{content:"";position:absolute;pointer-events:none;inset-block:.7rem;inset-inline-start:50%;border-inline-start:1px dashed var(--ce-line)}
 [data-builder-block][data-layout="section-features-garden-shared-bed-plan"] .feature-list>li:nth-child(even){border-inline-start:0;border-inline-end:3px solid var(--ce-line)}
}
@container community-editions (max-width:26em){
 [data-layout="section-faq-school-admissions-drawer"]>.shell{padding-inline:max(12px,4cqi)}
 [data-layout="section-faq-school-admissions-drawer"] .builder-faq-entries>details>summary{padding-inline:10px;font-size:calc(.72rem + 1.25cqi)}
 [data-layout="section-faq-school-admissions-drawer"] .builder-faq-entries>details>.content-copy{width:auto;max-width:none;margin-inline:4px;padding-inline:10px;font-size:calc(.72rem + 1cqi)}
}
CSS;
    }
}
