<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Input relationships and premise-led reading, using authored feature sentences. */
final class ReadingRelationships
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-features-handover-cause-spine"],[data-layout="section-features-premise-reading-flow"]){container-type:inline-size;--relationship-paper:#fff}
[data-builder-block]:is([data-layout="section-features-handover-cause-spine"],[data-layout="section-features-premise-reading-flow"])[data-tone="tint"]{--relationship-paper:#edf5fa}
[data-builder-block]:is([data-layout="section-features-handover-cause-spine"],[data-layout="section-features-premise-reading-flow"])[data-tone="dark"]{--relationship-paper:#152a36}
[data-builder-block]:is([data-layout="section-features-handover-cause-spine"],[data-layout="section-features-premise-reading-flow"]) .feature-list{display:block;list-style:none;margin:1.75rem 0 0;padding:0;min-width:0;max-width:none;line-height:1.8;overflow-wrap:normal;word-break:normal}
[data-builder-block]:is([data-layout="section-features-handover-cause-spine"],[data-layout="section-features-premise-reading-flow"]) .feature-list > li{display:block;width:auto;max-width:100%;min-width:0;margin:0 0 1.5rem;padding:0;border:0;border-radius:0;background:transparent;overflow-wrap:normal;word-break:normal}

/* Six contributors share a single direct input/result spine, without intermediate stages. */
[data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li:last-child{margin:1.5rem 0 0;padding:clamp(.65rem,2.5vw,1.25rem);border:2px solid currentColor;font-size:1.05rem;font-weight:650;line-height:1.6;background:var(--relationship-paper)}
@container(min-width:64em){
 [data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list{position:relative;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));grid-auto-rows:1fr;column-gap:1.5rem;row-gap:0;isolation:isolate}
 [data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list::before{content:"";position:absolute;inset-inline:0;inset-block-start:50%;block-size:1px;background:currentColor;z-index:-1}
 [data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li{margin:0;padding-inline:1rem;border-inline-start:1px solid currentColor}
 [data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li:nth-child(-n+3){grid-row:1;display:flex;align-items:flex-end;padding-block:0 2rem}
 [data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li:nth-child(n+4):nth-child(-n+6){grid-row:2;padding-block:2rem 0}
 [data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li:nth-child(1),[data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li:nth-child(4){grid-column:1}
 [data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li:nth-child(2),[data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li:nth-child(5){grid-column:2}
 [data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li:nth-child(3),[data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li:nth-child(6){grid-column:3}
 [data-builder-block][data-layout="section-features-handover-cause-spine"] .feature-list > li:last-child{grid-column:4;grid-row:1/3;display:flex;align-items:center;margin:0;padding:1.25rem;border:2px solid currentColor;background:var(--relationship-paper)}
}

/* The premise ends before the notes do; subsequent notes reclaim that reading measure. */
[data-builder-block][data-layout="section-features-premise-reading-flow"] .feature-list{display:flow-root}
[data-builder-block][data-layout="section-features-premise-reading-flow"] .feature-list > li:first-child{padding:clamp(.65rem,2.5vw,1.25rem);border-inline-start:4px solid var(--accent,currentColor);font-size:1.05rem;font-weight:650;line-height:1.55}
@container(min-width:56em){
 [data-builder-block][data-layout="section-features-premise-reading-flow"] .feature-list > li:first-child{float:inline-start;width:38%;max-width:25rem;font-size:1.3rem;margin:.25rem 2rem 1rem 0}
}
CSS;
    }
}
