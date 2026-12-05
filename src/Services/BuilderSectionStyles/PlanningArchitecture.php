<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Qualitative planning notes and native ordered preparation, with distinct reading architectures. */
final class PlanningArchitecture
{
    public static function css(): string
    {
        return <<<'CSS'
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"],.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"]){--pa-paper:#f7f3e9;--pa-ink:#263b41;--pa-muted:#4c5b5e;--pa-line:#abb7b4;--pa-panel:#ece8dc;--builder-ink:var(--pa-ink);--muted:var(--pa-muted);background:var(--pa-paper);color:var(--pa-ink);container-type:inline-size;container-name:planning-architecture;padding-block:clamp(2.5rem,6vw,5rem)}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"],.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"])[data-tone="tint"]{--pa-paper:#e9f0ed;--pa-panel:#dfe8e3}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"],.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"])[data-tone="dark"]{--pa-paper:#1d3035;--pa-ink:#f9f3e7;--pa-muted:#d0dcd8;--pa-line:#7f9693;--pa-panel:#2d4448}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"],.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"])>.shell{max-width:76rem;margin:auto;padding-inline:clamp(1rem,4vw,3rem)}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"],.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"])>.shell>h2{max-width:24ch;margin:0 0 2.5rem;font-size:clamp(2rem,4vw,3.25rem);line-height:1.08;letter-spacing:-.045em;font-weight:750;overflow-wrap:anywhere}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"]) .builder-fact-list{display:grid;grid-template-columns:minmax(0,1fr);gap:0;margin:0;padding:0;list-style:none;min-width:0}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"]) .builder-fact-list>li{display:grid;gap:.75rem;min-width:0;width:auto;max-width:100%;border:0;border-radius:0;padding:1.5rem 0;margin:0;overflow-wrap:anywhere}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"]) .builder-fact-list strong{font-size:1.5rem;line-height:1.2;letter-spacing:-.025em;font-weight:750;min-width:0}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"]) .builder-fact-list span{font-size:1rem;line-height:1.7;margin:0;color:var(--pa-muted);min-width:0}
/* The shared document opens with scope and closes with the next decision. */
.builder-facts[data-layout="section-facts-scope-bookends"] .builder-fact-list{border-inline:1px solid var(--pa-line);padding-inline:1.5rem}
.builder-facts[data-layout="section-facts-scope-bookends"] .builder-fact-list>li{border-block-end:1px solid var(--pa-line)}
.builder-facts[data-layout="section-facts-scope-bookends"] .builder-fact-list>li:is(:first-child,:last-child){background:var(--pa-ink);color:var(--pa-paper);max-width:none;padding:1.5rem;margin-inline:-1.5rem;border:0;border-inline-start:5px solid var(--accent)}
.builder-facts[data-layout="section-facts-scope-bookends"] .builder-fact-list>li:is(:first-child,:last-child) span{color:inherit}
.builder-facts[data-layout="section-facts-scope-bookends"] .builder-fact-list>li:only-child{margin-block:0}
/* A title is the common enquiry; every definition remains a peer. */
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list>li{border-block-start:1px solid var(--pa-line)}
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list strong{font-size:1.125rem;text-transform:uppercase;letter-spacing:.08em}
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list span{font-size:1.125rem;line-height:1.65;color:inherit}
:is(.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"]) .builder-structured-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:2rem;min-width:0;margin:0;padding:0;list-style:none;counter-reset:builder-step}
:is(.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"]) .builder-structured-list>.builder-entry{display:grid;grid-template-columns:minmax(0,1fr);align-items:start;gap:1rem;width:auto;max-width:100%;min-width:0;margin:0;padding:0;background:transparent;border:0;border-radius:0;box-shadow:none;overflow:visible;counter-increment:builder-step}
:is(.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"]) .builder-entry::before{content:counter(builder-step,decimal-leading-zero);min-width:0;font-size:1.25rem;line-height:1.1;font-weight:750;font-variant-numeric:tabular-nums;letter-spacing:-.06em;flex:none}
:is(.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"]) .builder-entry-copy{display:contents;padding:0;min-width:0}
:is(.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"]) .builder-entry h3{margin:0;font-size:1.5rem;line-height:1.2;font-weight:750;letter-spacing:-.025em;min-width:0;max-width:100%;overflow-wrap:anywhere}
:is(.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"]) .builder-entry .content-copy{max-width:none;min-width:0;font-size:1rem;line-height:1.75;color:var(--pa-muted);overflow-wrap:anywhere}
/* Number and action share the upper tier; preparation spans beneath both. */
.builder-process[data-layout="section-process-stage-placards"] .builder-structured-list>.builder-entry{border-block-start:1px solid var(--pa-line);padding-block-start:1.25rem}
.builder-process[data-layout="section-process-stage-placards"] .builder-entry::before{font-size:clamp(3rem,9vw,7rem);line-height:.9;display:block;letter-spacing:-.075em}
.builder-process[data-layout="section-process-stage-placards"] .builder-entry h3{font-size:clamp(1.5rem,3.5vw,2.5rem);max-width:20ch}
.builder-process[data-layout="section-process-stage-placards"] .builder-entry .content-copy{padding:1.25rem;background:var(--pa-panel);border-inline-start:4px solid var(--accent)}
/* Three actions share a numbered bridge and a lower preparation register. */
.builder-process[data-layout="section-process-preparation-bridge"] .builder-structured-list>.builder-entry{border-block-start:1px solid var(--pa-line);padding-block-start:1.25rem}
.builder-process[data-layout="section-process-preparation-bridge"] .builder-entry::before{border:2px solid var(--pa-ink);border-radius:50%;width:3rem;height:3rem;display:grid;place-items:center;letter-spacing:-.03em;font-size:1rem;background:var(--pa-paper)}
@container planning-architecture (min-width:54em){
.builder-facts[data-layout="section-facts-scope-bookends"] .builder-fact-list{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:2.5rem;padding-inline:2.5rem}
.builder-facts[data-layout="section-facts-scope-bookends"] .builder-fact-list>li:is(:first-child,:last-child){grid-column:1/-1;grid-template-columns:minmax(0,1fr) minmax(0,2fr);gap:2.5rem;margin-inline:-2.5rem;padding:2rem 2.5rem;align-items:start}
.builder-facts[data-layout="section-facts-scope-bookends"] .builder-fact-list>li:only-child{grid-template-columns:minmax(0,1fr)}
.builder-facts[data-layout="section-facts-shared-title-compass"]>.shell{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,.85fr) minmax(0,1fr);gap:0 3rem;align-items:center}
.builder-facts[data-layout="section-facts-shared-title-compass"]>.shell>h2{grid-column:2;grid-row:1/4;margin:0;text-align:center;font-size:clamp(2rem,3.6vw,3rem);line-height:1.1;padding-block:2rem;border-block:4px solid var(--accent);max-width:none}
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list{display:contents}
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list>li{position:relative;grid-column:1;padding-block:1.5rem;padding-inline-end:2rem;border-block-start:1px solid var(--pa-line)}
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list>li:nth-child(even){grid-column:3;padding-inline-end:0;padding-inline-start:2rem}
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list>li:nth-child(-n+2){grid-row:1}
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list>li:nth-child(n+3):nth-child(-n+4){grid-row:2}
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list>li:nth-child(n+5){grid-row:3}
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list>li::after{content:"";position:absolute;inset-block-start:2rem;inset-inline-end:.4rem;width:1rem;height:1rem;border-block-start:2px solid var(--pa-line);border-inline-end:2px solid var(--pa-line);transform:rotate(45deg)}
.builder-facts[data-layout="section-facts-shared-title-compass"] .builder-fact-list>li:nth-child(even)::after{inset-inline-start:.4rem;inset-inline-end:auto;transform:rotate(225deg)}
.builder-process[data-layout="section-process-stage-placards"] .builder-structured-list.row{gap:2.5rem}
.builder-process[data-layout="section-process-stage-placards"] .builder-structured-list>.builder-entry{grid-template-columns:minmax(0,1fr) minmax(0,2fr);column-gap:3rem;row-gap:1.5rem;padding-block-start:1.75rem}
.builder-process[data-layout="section-process-stage-placards"] .builder-entry::before{grid-row:1;grid-column:1}
.builder-process[data-layout="section-process-stage-placards"] .builder-entry h3{grid-row:1;grid-column:2;align-self:center;font-size:clamp(2rem,4.3vw,3.5rem);max-width:24ch}
.builder-process[data-layout="section-process-stage-placards"] .builder-entry .content-copy{grid-row:2;grid-column:1/-1;padding:1.5rem 2rem;font-size:1.125rem;max-width:none}
.builder-process[data-layout="section-process-preparation-bridge"] .builder-structured-list.row{grid-template-columns:repeat(3,minmax(0,1fr));gap:1.25rem 0}
.builder-process[data-layout="section-process-preparation-bridge"] .builder-structured-list>.builder-entry{grid-row:span 3;grid-template-rows:subgrid;grid-template-columns:minmax(0,1fr);gap:1.25rem;padding:0;border:0;position:relative}
.builder-process[data-layout="section-process-preparation-bridge"] .builder-entry h3{grid-row:1;padding-inline:1.5rem;border-inline-start:1px solid var(--pa-line);font-size:1.75rem;max-width:none}
.builder-process[data-layout="section-process-preparation-bridge"] .builder-entry::before{grid-row:2;grid-column:1;position:relative;z-index:1;margin-inline-start:1.5rem}
.builder-process[data-layout="section-process-preparation-bridge"] .builder-entry::after{content:"";grid-row:2;grid-column:1;align-self:center;width:100%;height:2px;background:var(--pa-ink)}
.builder-process[data-layout="section-process-preparation-bridge"] .builder-entry .content-copy{grid-row:3;padding:0 1.5rem 2rem;border-inline-start:1px solid var(--pa-line)}
.builder-process[data-layout="section-process-preparation-bridge"] .builder-entry:only-child{grid-column:1/-1;max-width:46rem}
}
@container planning-architecture (max-width:24em){
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"],.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"])>.shell>h2{font-size:max(1rem,8.5cqi);max-width:none}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"]) .builder-fact-list{padding-inline:0;border-inline:0}
.builder-facts[data-layout="section-facts-scope-bookends"] .builder-fact-list>li:is(:first-child,:last-child){padding:1rem .5rem;margin-inline:0}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"]) .builder-fact-list strong{font-size:max(1rem,6cqi);max-width:none;letter-spacing:-.02em}
:is(.builder-facts[data-layout="section-facts-scope-bookends"],.builder-facts[data-layout="section-facts-shared-title-compass"]) .builder-fact-list span{font-size:1rem}
:is(.builder-process[data-layout="section-process-stage-placards"],.builder-process[data-layout="section-process-preparation-bridge"]) .builder-entry h3{font-size:max(1rem,7cqi);max-width:none}
.builder-process[data-layout="section-process-stage-placards"] .builder-entry .content-copy{padding:1rem .75rem}
}
CSS;
    }
}
