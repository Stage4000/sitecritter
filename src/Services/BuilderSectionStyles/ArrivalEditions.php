<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Wayfinding, visitor-readiness and booking layouts built from native sections. */
final class ArrivalEditions
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-faq-venue-quiet-visit-sidebar"],[data-layout="section-facts-harbor-departure-board"],[data-layout="section-features-venue-access-handoff-map"],[data-layout="section-process-makers-market-foldout"],[data-layout="section-cards-dining-counter-dispatch"],[data-layout="section-cta-print-class-reservation-half-sheet"],[data-layout="section-facts-fitting-room-preparation-tags"],[data-layout="section-faq-climbing-centre-induction-dossier"]){--av-paper:#f3eee6;--av-face:#fffaf2;--av-ink:#23272e;--av-line:#635d64;--av-panel:#eee0cf;--av-reverse:#fff9ec;--builder-ink:var(--av-ink);background:var(--av-paper);color:var(--av-ink);container:arrival/inline-size;padding-block:clamp(2.5rem,6vw,6rem)}
[data-builder-block][data-layout="section-faq-venue-quiet-visit-sidebar"]{--av-paper:#e9ecf2;--av-face:#f9fbff;--av-ink:#2d3449;--av-line:#5c6681;--av-panel:#dce3f2}
[data-builder-block][data-layout="section-facts-harbor-departure-board"]{--av-paper:#e7eeec;--av-face:#f6fafa;--av-ink:#183832;--av-line:#376660;--av-panel:#cce0dc}
[data-builder-block][data-layout="section-features-venue-access-handoff-map"]{--av-paper:#f7efe0;--av-face:#fffcf2;--av-ink:#3a2e25;--av-line:#795b47;--av-panel:#eadcc4}
[data-builder-block][data-layout="section-process-makers-market-foldout"]{--av-paper:#edf0e6;--av-face:#fbfff1;--av-ink:#263528;--av-line:#58705a;--av-panel:#dce7d1}
[data-builder-block][data-layout="section-cards-dining-counter-dispatch"]{--av-paper:#f6eae4;--av-face:#fff9f0;--av-ink:#402c27;--av-line:#80584d;--av-panel:#efd5c6}
[data-builder-block][data-layout="section-cta-print-class-reservation-half-sheet"]{--av-paper:#e7ecf6;--av-face:#f8fbff;--av-ink:#273859;--av-line:#516889;--av-panel:#d3dff3}
[data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"]{--av-paper:#eee7f2;--av-face:#fff9ff;--av-ink:#47334d;--av-line:#77577d;--av-panel:#e7d9ea}
[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"]{--av-paper:#f0ede4;--av-face:#fbfaf3;--av-ink:#34332a;--av-line:#6e6953;--av-panel:#e8e2d0}
[data-builder-block]:is([data-layout="section-faq-venue-quiet-visit-sidebar"],[data-layout="section-facts-harbor-departure-board"],[data-layout="section-features-venue-access-handoff-map"],[data-layout="section-process-makers-market-foldout"],[data-layout="section-cards-dining-counter-dispatch"],[data-layout="section-cta-print-class-reservation-half-sheet"],[data-layout="section-facts-fitting-room-preparation-tags"],[data-layout="section-faq-climbing-centre-induction-dossier"])[data-tone="tint"]{--av-paper:#ecf2f3;--av-face:#f9feff;--av-ink:#233d43;--av-line:#4b7075;--av-panel:#daebe9}
[data-builder-block]:is([data-layout="section-faq-venue-quiet-visit-sidebar"],[data-layout="section-facts-harbor-departure-board"],[data-layout="section-features-venue-access-handoff-map"],[data-layout="section-process-makers-market-foldout"],[data-layout="section-cards-dining-counter-dispatch"],[data-layout="section-cta-print-class-reservation-half-sheet"],[data-layout="section-facts-fitting-room-preparation-tags"],[data-layout="section-faq-climbing-centre-induction-dossier"])[data-tone="dark"]{--av-paper:#24282c;--av-face:#2e3737;--av-ink:#fffbf0;--av-line:#b3c6be;--av-panel:#3a4b49;--av-reverse:#202e2d}
[data-builder-block]:is([data-layout="section-faq-venue-quiet-visit-sidebar"],[data-layout="section-facts-harbor-departure-board"],[data-layout="section-features-venue-access-handoff-map"],[data-layout="section-process-makers-market-foldout"],[data-layout="section-cards-dining-counter-dispatch"],[data-layout="section-cta-print-class-reservation-half-sheet"],[data-layout="section-facts-fitting-room-preparation-tags"],[data-layout="section-faq-climbing-centre-induction-dossier"])>.shell{max-width:72rem;margin-inline:auto;padding-inline:clamp(12px,4cqi,48px)}
[data-builder-block]:is([data-layout="section-faq-venue-quiet-visit-sidebar"],[data-layout="section-facts-harbor-departure-board"],[data-layout="section-features-venue-access-handoff-map"],[data-layout="section-process-makers-market-foldout"],[data-layout="section-cards-dining-counter-dispatch"],[data-layout="section-cta-print-class-reservation-half-sheet"],[data-layout="section-facts-fitting-room-preparation-tags"],[data-layout="section-faq-climbing-centre-induction-dossier"]) h2{color:inherit;font-size:clamp(1.55rem,5.7cqi,4.25rem);line-height:1.04;letter-spacing:-.044em;font-weight:770;margin:0 0 clamp(1.15rem,3.8cqi,2.6rem)}
[data-builder-block]:is([data-layout="section-faq-venue-quiet-visit-sidebar"],[data-layout="section-facts-harbor-departure-board"],[data-layout="section-features-venue-access-handoff-map"],[data-layout="section-process-makers-market-foldout"],[data-layout="section-cards-dining-counter-dispatch"],[data-layout="section-cta-print-class-reservation-half-sheet"],[data-layout="section-facts-fitting-room-preparation-tags"],[data-layout="section-faq-climbing-centre-induction-dossier"]) :is(h2,h3,summary,span,strong,li,p,a,.content-copy){min-width:0;overflow-wrap:anywhere}
[data-builder-block][data-layout="section-faq-venue-quiet-visit-sidebar"] h2{padding:clamp(12px,3cqi,30px);background:var(--av-panel);border-block-end:.35rem solid var(--av-line)}
[data-builder-block][data-layout="section-faq-venue-quiet-visit-sidebar"] .builder-faq-entries.row,[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] .builder-faq-entries.row{margin:0;gap:0}
[data-builder-block][data-layout="section-faq-venue-quiet-visit-sidebar"] .builder-faq-entries>details,[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] .builder-faq-entries>details{box-sizing:border-box;width:auto;margin:0;min-width:0;border:0;border-block-end:1px solid var(--av-line);border-radius:0;background:none;padding:clamp(10px,2cqi,20px)}
[data-builder-block][data-layout="section-faq-venue-quiet-visit-sidebar"] .builder-faq-entries>details:first-child{border-block-start:1px solid var(--av-line)}
[data-builder-block][data-layout="section-faq-venue-quiet-visit-sidebar"] summary,[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] summary{min-height:44px;color:var(--av-ink);font-weight:740}
[data-builder-block][data-layout="section-faq-venue-quiet-visit-sidebar"] summary:focus-visible,[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] summary:focus-visible{outline:3px solid var(--av-ink);outline-offset:3px}
[data-builder-block][data-layout="section-faq-venue-quiet-visit-sidebar"] details>.content-copy,[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] details>.content-copy{margin:.5rem 0 0;max-width:62ch;color:inherit;font-size:calc(.76rem + .45cqi)}
[data-builder-block][data-layout="section-facts-harbor-departure-board"] h2{border-block:double var(--av-line);padding-block:.55rem}
[data-builder-block][data-layout="section-facts-harbor-departure-board"] .builder-fact-list.row,[data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"] .builder-fact-list.row{grid-template-columns:minmax(0,1fr);margin:0;gap:0}
[data-builder-block][data-layout="section-facts-harbor-departure-board"] .builder-fact-list>li,[data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"] .builder-fact-list>li{width:auto;padding:clamp(12px,3cqi,29px);border:0;border-radius:0;background:var(--av-face);color:inherit}
[data-builder-block][data-layout="section-facts-harbor-departure-board"] .builder-fact-list>li{border-block-end:1px solid var(--av-line)}
[data-builder-block][data-layout="section-facts-harbor-departure-board"] .builder-fact-list>li:first-child{grid-column:1/-1;background:var(--av-ink);color:var(--av-reverse)}
[data-builder-block][data-layout="section-facts-harbor-departure-board"] .builder-fact-list>li strong,[data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"] .builder-fact-list>li strong{font-size:clamp(1.04rem,3.4cqi,1.55rem);line-height:1.28;color:inherit}
[data-builder-block][data-layout="section-facts-harbor-departure-board"] .builder-fact-list>li span{font-weight:700;color:inherit}
[data-builder-block][data-layout="section-features-venue-access-handoff-map"] .feature-list.row{grid-template-columns:minmax(0,1fr);margin-inline:0;list-style:none;padding:0;gap:.6rem}
[data-builder-block][data-layout="section-features-venue-access-handoff-map"] .feature-list>li{position:relative;width:auto;margin:0;padding:clamp(12px,2.5cqi,28px);border:0;border-inline-start:.32rem solid var(--av-line);border-radius:0;background:var(--av-face);color:inherit}
[data-builder-block][data-layout="section-features-venue-access-handoff-map"] .feature-list>li strong{display:block;margin-bottom:.4rem;color:inherit;font-size:clamp(1.08rem,2.7cqi,1.48rem)}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row,[data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-structured-list.row{display:grid;grid-template-columns:minmax(0,1fr);margin:0;gap:0;padding:0}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list>.builder-entry,[data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-structured-list>.builder-entry{width:auto;max-width:none;margin:0;padding:0;border:0;border-radius:0;color:inherit;background:none;box-shadow:none}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list>.builder-entry{border-block-start:1px solid var(--av-line);padding:.85rem 0}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-entry-copy,[data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-entry-copy{padding:clamp(12px,2.8cqi,30px);min-width:0}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-entry-copy :is(h3,.content-copy),[data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-entry-copy :is(h3,.content-copy){color:inherit;margin:.3rem 0 0;max-width:none}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-entry-copy{background:var(--av-face)}
[data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-structured-list.row{gap:1rem}
[data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-structured-list>.builder-entry{background:var(--av-face);border-block-start:2px solid var(--av-line)}
[data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-entry-image{display:block;width:100%;min-width:0;max-width:none;height:auto;object-fit:contain;border-radius:0;margin:0}
[data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-entry-action,[data-builder-block][data-layout="section-cta-print-class-reservation-half-sheet"] .builder-cta-button{display:inline-flex;box-sizing:border-box;min-height:44px;max-width:100%;margin:.8rem 0 0;padding:.6rem .9rem;white-space:normal;color:var(--av-ink);background:var(--av-panel);border:1px solid var(--av-line);border-radius:0}
[data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-entry-action:focus-visible,[data-builder-block][data-layout="section-cta-print-class-reservation-half-sheet"] .builder-cta-button:focus-visible{outline:3px solid var(--av-ink);outline-offset:4px}
[data-builder-block][data-layout="section-cta-print-class-reservation-half-sheet"]>.shell{box-sizing:border-box;width:min(88%,61rem);padding:clamp(12px,4cqi,45px);background:var(--av-face);border:4px double var(--av-line);gap:.75rem}
[data-builder-block][data-layout="section-cta-print-class-reservation-half-sheet"] :is(h2,.content-copy){margin:0;color:inherit}
[data-builder-block][data-layout="section-cta-print-class-reservation-half-sheet"] .builder-cta-button{justify-self:start}
[data-builder-block][data-layout="section-cta-print-class-reservation-half-sheet"]>.shell:has(>.builder-cta-button)::before{content:"";grid-row:2;width:100%;border-block-start:2px dashed var(--av-line);pointer-events:none}
[data-builder-block][data-layout="section-cta-print-class-reservation-half-sheet"]>.shell>.builder-cta-button{grid-row:3;margin-block-start:.15rem}
[data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"] .builder-fact-list.row{gap:.75rem}
[data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"] .builder-fact-list>li{border:1px solid var(--av-line);position:relative;background:var(--av-face)}
[data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"] .builder-fact-list>li::after{content:"";position:absolute;inset-block-start:0;inset-inline-end:0;border-block-start:12px solid var(--av-panel);border-inline-start:12px solid transparent;pointer-events:none}
[data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"] .builder-fact-list>li span{color:inherit;line-height:1.35}
[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] .builder-faq-entries.row{display:grid;grid-template-columns:minmax(0,1fr);border:1px solid var(--av-line);background:var(--av-face)}
[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] .builder-faq-entries>details:last-child{border-block-end:0}
[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] details>.content-copy{padding:clamp(10px,2cqi,22px);background:var(--av-panel)}
@container arrival (min-width:48em){
 [data-builder-block][data-layout="section-faq-venue-quiet-visit-sidebar"]>.shell:has(h2){display:grid;grid-template-columns:minmax(0,4fr) minmax(0,8fr);gap:2rem;align-items:start}
 [data-builder-block][data-layout="section-faq-venue-quiet-visit-sidebar"] h2{font-size:clamp(2rem,4.7cqi,3.7rem);margin:0}
 [data-builder-block][data-layout="section-facts-harbor-departure-board"] .builder-fact-list.row,[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] .builder-faq-entries.row{grid-template-columns:repeat(2,minmax(0,1fr))}
 [data-builder-block][data-layout="section-facts-harbor-departure-board"] .builder-fact-list>li:last-child:nth-child(even){grid-column:1/-1}
 [data-builder-block][data-layout="section-facts-harbor-departure-board"] .builder-fact-list>li:nth-child(even),[data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] .builder-faq-entries>details:nth-child(odd){border-inline-end:1px solid var(--av-line)}
 [data-builder-block][data-layout="section-features-venue-access-handoff-map"] .feature-list>li:nth-child(3n+2){margin-inline-start:10%}
 [data-builder-block][data-layout="section-features-venue-access-handoff-map"] .feature-list>li:nth-child(3n){margin-inline-start:20%}
 [data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row{grid-template-columns:repeat(2,minmax(0,1fr));gap:0 1.7rem;position:relative}
 [data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row::after{content:"";position:absolute;inset-block:0;inset-inline-start:50%;border-inline-start:1px solid var(--av-line);pointer-events:none}
 [data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-structured-list>.builder-entry:has(.builder-entry-image){display:grid;grid-template-columns:minmax(0,5fr) minmax(0,7fr);align-items:center}
 [data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-structured-list>.builder-entry:has(.builder-entry-image) .builder-entry-image{grid-area:1/2;align-self:center}
 [data-builder-block][data-layout="section-cards-dining-counter-dispatch"] .builder-structured-list>.builder-entry:has(.builder-entry-image) .builder-entry-copy{grid-area:1/1}
 [data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"] .builder-fact-list.row{grid-template-columns:repeat(3,minmax(0,1fr))}
 [data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"] .builder-fact-list>li:last-child:nth-child(3n+1){grid-column:1/-1}
 [data-builder-block][data-layout="section-facts-fitting-room-preparation-tags"] .builder-fact-list>li:last-child:nth-child(3n+2){grid-column:2/-1}
 [data-builder-block][data-layout="section-faq-climbing-centre-induction-dossier"] .builder-faq-entries>details:nth-last-child(-n+2):nth-child(odd):not(:last-child){border-block-end:0}
}
/* Three panels fill one fold-out. The four-step market checklist keeps its two leaves. */
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child){gap:0;border-block:1px solid var(--av-line)}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child)>.builder-entry{display:grid;grid-template-columns:auto minmax(0,1fr);align-items:start;gap:clamp(.75rem,3cqi,1.5rem);border:0;padding-block:clamp(1rem,3cqi,2rem)}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child)>.builder-entry+.builder-entry{border-block-start:1px solid var(--av-line)}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child)>.builder-entry::before{font-variant-numeric:tabular-nums;font-size:clamp(1.25rem,4.5cqi,2.6rem);line-height:1.1;letter-spacing:-.04em}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child) .builder-entry-copy{padding:0;background:transparent}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child) .builder-entry-copy h3{font-size:clamp(1.15rem,2.1cqi,1.5rem);line-height:1.2;letter-spacing:-.025em;text-wrap:balance;margin:0}
[data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child) .builder-entry-copy .content-copy{margin-block-start:.7rem;max-width:50ch}
@container arrival (min-width:44em){
 [data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child){grid-template-columns:repeat(3,minmax(0,1fr))}
 [data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child)::after{content:none}
 [data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child)>.builder-entry{grid-template-columns:minmax(0,1fr);grid-template-rows:auto 1fr;gap:clamp(1.4rem,3cqi,2.5rem);padding-inline:clamp(1rem,2.3cqi,1.9rem)}
 [data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child)>.builder-entry+.builder-entry{border-block-start:0;border-inline-start:1px solid var(--av-line)}
 [data-builder-block][data-layout="section-process-makers-market-foldout"] .builder-structured-list.row:has(>li:nth-child(3):last-child)>.builder-entry:nth-child(2){background:var(--av-face)}
}
CSS;
    }
}
