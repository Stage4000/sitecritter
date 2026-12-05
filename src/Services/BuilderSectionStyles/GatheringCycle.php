<?php

declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** An ordered feedback cycle with an explicit linear fallback. */
final class GatheringCycle
{
    public static function css(): string
    {
        return <<<'CSS'
.builder-process[data-layout="section-process-gathering-planning-cycle"] { container-type:inline-size;container-name:gathering-cycle;--cycle-paper:#fff; }
.builder-process[data-layout="section-process-gathering-planning-cycle"][data-tone="tint"] { --cycle-paper:#edf5fa; }
.builder-process[data-layout="section-process-gathering-planning-cycle"][data-tone="dark"] { --cycle-paper:#152a36; }
.builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-structured-list { display:block;counter-reset:gathering-step;min-width:0;margin:1.75rem 0 0;padding:0; }
.builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-entry { display:grid;grid-template-columns:2.5rem minmax(0,1fr);gap:.75rem;width:auto;max-width:100%;min-width:0;margin:0 0 1.25rem;padding:1rem;border:1px solid currentColor;border-radius:0;background:var(--cycle-paper);counter-increment:gathering-step; }
.builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-entry::before { content:counter(gathering-step,decimal-leading-zero);font-size:1.2rem;line-height:1.5;font-weight:700;min-width:0; }
.builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-entry-copy { min-width:0;padding:0; }
.builder-process[data-layout="section-process-gathering-planning-cycle"] :is(h2,h3,.content-copy) { overflow-wrap:anywhere; }
.builder-process[data-layout="section-process-gathering-planning-cycle"] h3 { font-size:1.15rem;line-height:1.4; }
.builder-process[data-layout="section-process-gathering-planning-cycle"] .content-copy { line-height:1.7; }
@supports (grid-template-rows:subgrid) {
 @container gathering-cycle (min-width:70em) {
  .builder-process[data-layout="section-process-gathering-planning-cycle"] > .shell:has(>.builder-structured-list>.builder-entry:nth-child(6):last-child) { display:grid;grid-template-columns:repeat(3,minmax(0,1fr));grid-template-rows:repeat(4,auto);gap:1.25rem; }
  .builder-process[data-layout="section-process-gathering-planning-cycle"] .shell:has(>.builder-structured-list>.builder-entry:nth-child(6):last-child) > h2 { grid-column:2;grid-row:2/4;align-self:center;position:relative;z-index:1;margin:0;padding:1rem;background:var(--cycle-paper);font-size:clamp(1.5rem,2.8vw,2.1rem);line-height:1.25;text-align:center; }
  .builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-structured-list:has(>.builder-entry:nth-child(6):last-child) { position:relative;isolation:isolate;display:grid;grid-column:1/-1;grid-row:1/-1;grid-template-columns:subgrid;grid-template-rows:subgrid;gap:inherit;margin:0; }
  .builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-structured-list:has(>.builder-entry:nth-child(6):last-child)::after { content:"";position:absolute;inset:12% 16%;z-index:-1;border:2px solid currentColor;border-radius:50%;pointer-events:none; }
  .builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-entry { margin:0; }
  .builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-entry:nth-child(1) { grid-column:2;grid-row:1; }
  .builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-entry:nth-child(2) { grid-column:3;grid-row:2; }
  .builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-entry:nth-child(3) { grid-column:3;grid-row:3; }
  .builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-entry:nth-child(4) { grid-column:2;grid-row:4; }
  .builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-entry:nth-child(5) { grid-column:1;grid-row:3; }
  .builder-process[data-layout="section-process-gathering-planning-cycle"] .builder-entry:nth-child(6) { grid-column:1;grid-row:2; }
 }
}
CSS;
    }
}
