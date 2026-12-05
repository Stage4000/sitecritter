<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Two illustrated conversations, using only the existing typed renderer. */
final class SettingConversations
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-cards-enquiry-decision-bands"],[data-layout="section-content-setting-note-reading"]){container-type:inline-size;container-name:setting-conversations;--setting-paper:#fff;--setting-soft:#f3f5f2}
[data-builder-block]:is([data-layout="section-cards-enquiry-decision-bands"],[data-layout="section-content-setting-note-reading"])[data-tone="tint"]{--setting-paper:#edf5fa;--setting-soft:#e1edf4}
[data-builder-block]:is([data-layout="section-cards-enquiry-decision-bands"],[data-layout="section-content-setting-note-reading"])[data-tone="dark"]{--setting-paper:#152a36;--setting-soft:#203b49}
[data-builder-block]:is([data-layout="section-cards-enquiry-decision-bands"],[data-layout="section-content-setting-note-reading"]) :is(h2,h3,.content-copy){min-width:0;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-cards-enquiry-decision-bands"],[data-layout="section-content-setting-note-reading"]) h2{max-width:22ch;margin:0 0 2.5rem;font-size:clamp(2rem,4.4vw,3.8rem);line-height:1.08;letter-spacing:-.035em}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"]>.shell{padding-inline:20px}
/* Each subject opens on its own illustrated stage. The real link forms the decision band. */
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-structured-list{display:grid;grid-template-columns:minmax(0,1fr);gap:3.5rem;margin:0;padding:0}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry{display:grid;grid-template-columns:minmax(0,1fr);gap:0;min-width:0;width:100%;margin:0;padding:0;border:0;border-radius:0;background:var(--setting-soft);overflow:visible}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry-copy{display:contents}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry-image{grid-row:1;display:block;width:100%;max-width:100%;height:auto;aspect-ratio:auto;object-fit:contain;margin:0;border-radius:0}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] h3{grid-row:2;position:relative;margin:0;padding:clamp(16px,3vw,1.5rem);font-size:clamp(1.8rem,3.4vw,3rem);line-height:1.1;letter-spacing:-.025em}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] h3::before{content:"";display:block;width:2.5rem;height:.3rem;margin-block-end:1rem;background:var(--accent)}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry-action{grid-row:3;display:flex;justify-content:space-between;align-items:center;gap:1rem;min-width:44px;min-height:64px;width:100%;max-width:100%;margin:0;padding:1.15rem 16px;border:0;border-radius:0;background:var(--accent);color:var(--accent-text);font-size:1.1rem;line-height:1.4;white-space:normal;overflow-wrap:anywhere;text-decoration:none}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry-action::after{content:"";flex:0 0 .65rem;width:.65rem;height:.65rem;border-block-start:2px solid currentColor;border-inline-end:2px solid currentColor;transform:rotate(45deg);margin-inline-end:.25rem}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry-action:hover{text-decoration:underline;text-underline-offset:.2em}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry-action:focus-visible{outline:3px solid var(--builder-ink);outline-offset:4px}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry .content-copy{grid-row:4;max-width:75ch;margin:1.5rem 16px;padding:0 0 0 12px;border-inline-start:2px solid var(--accent);font-size:1rem;line-height:1.75}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry:not(:has(>.builder-entry-image)) h3{grid-row:1}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry:not(:has(>.builder-entry-image)) .builder-entry-action{grid-row:2}
.builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry:not(:has(>.builder-entry-image)) .content-copy{grid-row:3}
/* The first real reading group crosses the picture edge on an opaque surface. */
[data-builder-block][data-layout="section-content-setting-note-reading"]>.shell.row{display:block;min-width:0;margin-inline:auto;padding-inline:20px}
[data-builder-block][data-layout="section-content-setting-note-reading"] .builder-block-copy{width:100%;max-width:none;min-width:0;padding:0;margin:0}
[data-builder-block][data-layout="section-content-setting-note-reading"] .hero-image{width:100%;max-width:none;margin:0;padding:0;background:var(--setting-soft);border-radius:45% 45% 0 0;overflow:hidden}
[data-builder-block][data-layout="section-content-setting-note-reading"] .hero-image img{display:block;width:100%;max-width:100%;height:auto;margin:0;object-fit:contain;border-radius:0;box-shadow:none}
[data-builder-block][data-layout="section-content-setting-note-reading"] .content-copy{width:100%;max-width:none;margin:0;font-size:1rem;line-height:1.8}
[data-builder-block][data-layout="section-content-setting-note-reading"] .content-copy p{margin:0 0 1.15rem;orphans:3;widows:3}
[data-builder-block][data-layout="section-content-setting-note-reading"] .content-copy p:last-child{margin-block-end:0}
[data-builder-block][data-layout="section-content-setting-note-reading"] .builder-reading-before{position:relative;z-index:1;margin:0;padding:clamp(16px,3vw,1.5rem);background:var(--setting-soft);border-block-start:.4rem solid var(--accent)}
[data-builder-block][data-layout="section-content-setting-note-reading"] .builder-reading-before>p:first-child{font-size:1.2em;line-height:1.55;color:var(--builder-ink)}
[data-builder-block][data-layout="section-content-setting-note-reading"] .builder-reading-after{max-width:73ch;margin:2rem auto 0;padding-block-start:1.5rem;border-block-start:1px solid currentColor}
[data-builder-block][data-layout="section-content-setting-note-reading"] .builder-block-copy:not(:has(.builder-reading-before))>.content-copy{max-width:73ch;margin:1.5rem auto 0}
@container setting-conversations (min-width:54em){
 .builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry{grid-template-columns:minmax(0,4fr) minmax(0,6fr)}
 .builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry-image{grid-column:2;grid-row:1;align-self:center}
 .builder-cards[data-layout="section-cards-enquiry-decision-bands"] h3{grid-column:1;grid-row:1;align-self:center;padding:2.25rem}
 .builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry-action{grid-column:1/-1;grid-row:2;padding-inline:2.25rem}
 .builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry .content-copy{grid-column:1/-1;grid-row:3;max-width:76ch;margin:1.75rem 2.25rem 1.75rem auto;padding-inline-start:1.5rem;width:calc(100% - 7rem)}
 .builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry:nth-child(even) .builder-entry-image{grid-column:1}
 .builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry:nth-child(even) h3{grid-column:2}
 .builder-cards[data-layout="section-cards-enquiry-decision-bands"] .builder-entry:not(:has(>.builder-entry-image)) h3{grid-column:1/-1;max-width:24ch}
 [data-builder-block][data-layout="section-content-setting-note-reading"] .builder-block-copy:has(>.hero-image):has(.builder-reading-before){display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:0;align-items:center}
 [data-builder-block][data-layout="section-content-setting-note-reading"] .builder-block-copy>h2{grid-column:1/-1;grid-row:1;max-width:23ch}
 [data-builder-block][data-layout="section-content-setting-note-reading"] .builder-block-copy:has(>.hero-image):has(.builder-reading-before)>.content-copy{display:contents}
 [data-builder-block][data-layout="section-content-setting-note-reading"] .builder-block-copy>.hero-image{grid-column:6/-1;grid-row:2;align-self:start;margin-block-end:3rem}
 [data-builder-block][data-layout="section-content-setting-note-reading"] .builder-block-copy:has(>.hero-image) .builder-reading-before{grid-column:1/8;grid-row:2;align-self:end;margin-block-start:7rem;padding:2.5rem;background:var(--setting-paper);box-shadow:0 16px 44px #0000000d}
 [data-builder-block][data-layout="section-content-setting-note-reading"] .builder-block-copy:has(>.hero-image) .builder-reading-after{grid-column:4/-1;grid-row:3;margin:3rem 0 0;max-width:73ch;padding-block-start:2rem}
}
CSS;
    }
}
