<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

final class ReadingScopeStudies
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-content-composite-masthead-flow"],[data-layout="section-content-picture-title-masthead"],[data-layout="section-features-nested-scope-boundaries"],[data-layout="section-features-shared-purpose-compass"]){container-type:inline-size;container-name:reading-scope;--scope-paper:#fff;--scope-soft:#f0f3ef;--scope-rule:#bfcac7}
[data-builder-block]:is([data-layout="section-content-composite-masthead-flow"],[data-layout="section-content-picture-title-masthead"],[data-layout="section-features-nested-scope-boundaries"],[data-layout="section-features-shared-purpose-compass"])[data-tone="tint"]{--scope-paper:#edf5fa;--scope-soft:#e1edf4;--scope-rule:#afc5d1}
[data-builder-block]:is([data-layout="section-content-composite-masthead-flow"],[data-layout="section-content-picture-title-masthead"],[data-layout="section-features-nested-scope-boundaries"],[data-layout="section-features-shared-purpose-compass"])[data-tone="dark"]{--scope-paper:#152a36;--scope-soft:#203b49;--scope-rule:#587580}
[data-builder-block]:is([data-layout="section-content-composite-masthead-flow"],[data-layout="section-content-picture-title-masthead"],[data-layout="section-features-nested-scope-boundaries"],[data-layout="section-features-shared-purpose-compass"])>.shell{display:block;min-width:0;margin-inline:auto;padding-inline:20px}
[data-builder-block]:is([data-layout="section-content-composite-masthead-flow"],[data-layout="section-content-picture-title-masthead"],[data-layout="section-features-nested-scope-boundaries"],[data-layout="section-features-shared-purpose-compass"]) h2{max-width:24ch;margin:0 0 2rem;font-size:clamp(1.6rem,3.8vw,3.3rem);line-height:1.12;letter-spacing:-.035em;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block]:is([data-layout="section-content-composite-masthead-flow"],[data-layout="section-content-picture-title-masthead"]) .builder-block-copy{display:flow-root;width:100%;max-width:none;min-width:0;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-content-composite-masthead-flow"],[data-layout="section-content-picture-title-masthead"]) .hero-image{width:100%;max-width:46rem;margin:0 0 1.5rem;padding:0}
[data-builder-block]:is([data-layout="section-content-composite-masthead-flow"],[data-layout="section-content-picture-title-masthead"]) .hero-image img{display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
[data-builder-block]:is([data-layout="section-content-composite-masthead-flow"],[data-layout="section-content-picture-title-masthead"]) .content-copy{width:auto;max-width:none;min-width:0;margin:0;font-size:1rem;line-height:1.85;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block]:is([data-layout="section-content-composite-masthead-flow"],[data-layout="section-content-picture-title-masthead"]) .content-copy p{margin:0 0 1.4rem;orphans:3;widows:3}
[data-builder-block][data-layout="section-content-composite-masthead-flow"] h2{padding-block-start:1.25rem;border-block-start:5px solid var(--accent)}
[data-builder-block][data-layout="section-content-composite-masthead-flow"] .hero-image{padding:12px;background:var(--scope-soft);border-block-end:1px solid var(--scope-rule)}
[data-builder-block][data-layout="section-content-picture-title-masthead"] h2{padding-block-start:1.25rem;border-block-start:4px solid var(--accent)}
[data-builder-block][data-layout="section-content-picture-title-masthead"] .builder-reading-after{padding-block-start:1.5rem;border-block-start:1px solid var(--scope-rule);margin-block-start:1.5rem}
[data-builder-block]:is([data-layout="section-features-nested-scope-boundaries"],[data-layout="section-features-shared-purpose-compass"]) .feature-list{display:block;min-width:0;max-width:none;margin:0;padding:0;list-style:none;line-height:1.75;overflow-wrap:normal;word-break:normal;hyphens:manual}
[data-builder-block]:is([data-layout="section-features-nested-scope-boundaries"],[data-layout="section-features-shared-purpose-compass"]) .feature-list>li{display:block;width:100%;max-width:100%;min-width:0;margin:0 0 1.25rem;padding:16px;border:1px solid var(--scope-rule);border-inline-start:4px solid var(--accent);border-radius:0;background:var(--scope-soft);font-size:1.05rem}
/* Each continuing outer perimeter contains the later, narrower physical scopes. */
[data-builder-block][data-layout="section-features-nested-scope-boundaries"] h2{max-width:20ch}
/* Four independent concerns share a purpose, without an implied sequence. */
[data-builder-block][data-layout="section-features-shared-purpose-compass"] h2{max-width:22ch}
@container reading-scope (min-width:58em){
 [data-builder-block][data-layout="section-content-composite-masthead-flow"] .builder-block-copy:has(>.hero-image)>h2{float:inline-start;width:34%;max-width:none;margin:0 2rem 1.25rem 0;padding-block-start:1.5rem;font-size:clamp(2rem,3.8vw,3.1rem)}
 [data-builder-block][data-layout="section-content-composite-masthead-flow"] .builder-block-copy:has(>.hero-image)>.hero-image{float:inline-start;clear:inline-start;width:34%;max-width:none;margin:0 2rem 1.5rem 0}
 [data-builder-block][data-layout="section-content-composite-masthead-flow"] .content-copy{max-width:none}
 [data-builder-block][data-layout="section-content-picture-title-masthead"] .builder-block-copy:has(>.hero-image){display:grid;grid-template-columns:repeat(12,minmax(0,1fr));column-gap:0;row-gap:2.5rem}
 [data-builder-block][data-layout="section-content-picture-title-masthead"] .builder-block-copy:has(>.hero-image)>h2{grid-column:1/7;grid-row:1;align-self:end;position:relative;z-index:1;max-width:none;margin:0 0 2rem;padding:1.75rem 2rem 1.75rem 0;background:var(--scope-paper);border-block-start:0;border-block-end:5px solid var(--accent)}
 [data-builder-block][data-layout="section-content-picture-title-masthead"] .builder-block-copy>.hero-image{grid-column:4/-1;grid-row:1;max-width:none;margin:0;padding:18px;background:var(--scope-soft)}
 [data-builder-block][data-layout="section-content-picture-title-masthead"] .builder-block-copy>.content-copy{grid-column:1/-1;grid-row:2}
 [data-builder-block][data-layout="section-content-picture-title-masthead"] .content-copy:has(>.builder-reading-after){display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:3rem}
 [data-builder-block][data-layout="section-content-picture-title-masthead"] .builder-reading-after{padding:0 0 0 2rem;border-block-start:0;border-inline-start:1px solid var(--scope-rule);margin:0}
 [data-builder-block][data-layout="section-features-nested-scope-boundaries"] .feature-list:has(>li:nth-child(4):last-child){position:relative;display:block;padding-block-end:1.5rem;overflow:hidden;border-block-end:1px solid var(--scope-rule);background:var(--scope-soft)}
 [data-builder-block][data-layout="section-features-nested-scope-boundaries"] .feature-list:has(>li:nth-child(4):last-child)>li{position:relative;width:auto;margin:0;padding:1.5rem 2rem 1.5rem 2.5rem;border:0;border-block-start:1px solid var(--scope-rule);background:transparent;font-size:1.2rem;line-height:1.7}
 [data-builder-block][data-layout="section-features-nested-scope-boundaries"] .feature-list:has(>li:nth-child(4):last-child)>li::before{content:"";position:absolute;inset-block:0 -9999px;inset-inline-start:0;width:1px;background:var(--scope-rule)}
 [data-builder-block][data-layout="section-features-nested-scope-boundaries"] .feature-list:has(>li:nth-child(4):last-child)>li:first-child{border-block-start:5px solid var(--accent);font-size:1.35rem;color:var(--builder-ink)}
 [data-builder-block][data-layout="section-features-nested-scope-boundaries"] .feature-list:has(>li:nth-child(4):last-child)>li:nth-child(2){margin-inline-start:3rem}
 [data-builder-block][data-layout="section-features-nested-scope-boundaries"] .feature-list:has(>li:nth-child(4):last-child)>li:nth-child(3){margin-inline-start:6rem}
 [data-builder-block][data-layout="section-features-nested-scope-boundaries"] .feature-list:has(>li:nth-child(4):last-child)>li:nth-child(4){margin-inline-start:9rem}
 [data-builder-block][data-layout="section-features-shared-purpose-compass"]>.shell:has(.feature-list>li:nth-child(4):last-child){display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.15fr) minmax(0,1fr);grid-template-rows:auto auto auto;gap:1.75rem;align-items:center}
 [data-builder-block][data-layout="section-features-shared-purpose-compass"]>.shell:has(.feature-list>li:nth-child(4):last-child)>h2{grid-column:2;grid-row:2;display:flex;align-items:center;justify-content:center;min-height:17rem;aspect-ratio:1;max-width:none;margin:0;padding:1.5rem;border:1px solid var(--scope-rule);border-radius:50%;font-size:2rem;text-align:center;background:var(--scope-soft)}
 [data-builder-block][data-layout="section-features-shared-purpose-compass"] .feature-list:has(>li:nth-child(4):last-child){display:contents}
 [data-builder-block][data-layout="section-features-shared-purpose-compass"] .feature-list:has(>li:nth-child(4):last-child)>li{width:auto;margin:0;padding:1rem 1.25rem;background:transparent;border:0;font-size:1.15rem;line-height:1.7}
 [data-builder-block][data-layout="section-features-shared-purpose-compass"] .feature-list:has(>li:nth-child(4):last-child)>li:first-child{grid-column:2;grid-row:1;text-align:center;border-block-end:3px solid var(--accent)}
 [data-builder-block][data-layout="section-features-shared-purpose-compass"] .feature-list:has(>li:nth-child(4):last-child)>li:nth-child(2){grid-column:3;grid-row:2;border-inline-start:3px solid var(--accent)}
 [data-builder-block][data-layout="section-features-shared-purpose-compass"] .feature-list:has(>li:nth-child(4):last-child)>li:nth-child(3){grid-column:2;grid-row:3;text-align:center;border-block-start:3px solid var(--accent)}
 [data-builder-block][data-layout="section-features-shared-purpose-compass"] .feature-list:has(>li:nth-child(4):last-child)>li:nth-child(4){grid-column:1;grid-row:2;border-inline-end:3px solid var(--accent);text-align:end}
}
CSS;
    }
}
