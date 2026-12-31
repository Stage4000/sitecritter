<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Eight complete native sections with independent professional compositions. */
final class ProfessionalConversations
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"],[data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"],[data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"],[data-layout="section-features-opening-brief-checks"],[data-layout="section-features-editorial-preparation-notes"]){--pc-paper:#f5f1e8;--pc-ink:#243b42;--pc-muted:#4b5d62;--pc-rule:#a8b9b5;--pc-panel:#fffdf7;--builder-ink:var(--pc-ink);--muted:var(--pc-muted);background:var(--pc-paper);color:var(--pc-ink);container-type:inline-size;container-name:professional-conversations;padding-block:clamp(2.5rem,6vw,5rem)}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"],[data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"],[data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"],[data-layout="section-features-opening-brief-checks"],[data-layout="section-features-editorial-preparation-notes"])[data-tone="tint"]{--pc-paper:#e7eeea;--pc-panel:#f5f8f1}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"],[data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"],[data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"],[data-layout="section-features-opening-brief-checks"],[data-layout="section-features-editorial-preparation-notes"])[data-tone="dark"]{--pc-paper:#1b3039;--pc-ink:#f6f2e5;--pc-muted:#d1dcd6;--pc-rule:#77918c;--pc-panel:#29424a}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"],[data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"],[data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"],[data-layout="section-features-opening-brief-checks"],[data-layout="section-features-editorial-preparation-notes"])>.shell{max-width:76rem;margin:auto;padding-inline:clamp(1rem,4vw,3rem)}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"],[data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"],[data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"],[data-layout="section-features-opening-brief-checks"],[data-layout="section-features-editorial-preparation-notes"]) h2{max-width:24ch;margin:0 0 1.5rem;font-size:clamp(2rem,4.5vw,3.5rem);font-weight:750;line-height:1.08;letter-spacing:-.045em;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"],[data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"],[data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"],[data-layout="section-features-opening-brief-checks"],[data-layout="section-features-editorial-preparation-notes"]) .content-copy{font-size:1.125rem;line-height:1.7;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"])>.shell{display:grid;grid-template-columns:minmax(0,1fr);gap:1.75rem;align-items:stretch;justify-items:stretch}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"]) .builder-block-copy{min-width:0}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"]) .content-copy{max-width:56ch;margin:0;color:var(--pc-muted)}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"]) .builder-cta-button{display:flex;align-items:center;justify-content:center;gap:1rem;min-width:44px;min-height:48px;max-width:100%;margin:0;padding:1rem 1.5rem;border:0;border-radius:0;background:var(--accent);color:var(--accent-text);font-size:1.125rem;font-weight:750;line-height:1.3;text-decoration:none;white-space:normal;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"]) .builder-cta-button:focus-visible{outline:3px solid var(--pc-ink);outline-offset:5px}
[data-builder-block][data-layout="section-cta-enquiry-doorway"] .builder-cta-button::after{content:"↗";font-size:1.8em;font-weight:400;line-height:1}
[data-builder-block][data-layout="section-cta-occasion-centre-stage"]>.shell{justify-items:center;text-align:center;border-block:1px solid var(--pc-rule);padding-block:2.5rem;position:relative}
[data-builder-block][data-layout="section-cta-occasion-centre-stage"] h2{max-width:17ch;margin:0 auto 1.5rem}
[data-builder-block][data-layout="section-cta-occasion-centre-stage"] .content-copy{max-width:48ch;margin:auto}
[data-builder-block][data-layout="section-cta-occasion-centre-stage"] .builder-cta-button{width:fit-content;border-radius:999px;padding:1rem 2rem}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-shell{display:grid;grid-template-columns:minmax(0,1fr);gap:2rem;max-width:none;min-width:0;margin:0}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-shell>div:first-child{min-width:0;max-width:none}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-shell>div:first-child>.content-copy{max-width:56ch;color:var(--pc-muted);font-size:1rem;line-height:1.75}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-shell>div:first-child>.small-note{font-size:.875rem;line-height:1.6;color:var(--pc-muted)}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form{display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;min-width:0;max-width:100%;margin:0;padding:1.5rem;background:var(--pc-panel);border:1px solid var(--pc-rule);border-radius:0;box-shadow:none}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form label{display:grid;grid-template-columns:minmax(0,1fr);align-content:start;gap:.5rem;min-width:0;max-width:100%;width:auto;margin:0;padding:0;font-size:1rem;line-height:1.5;color:var(--pc-ink)}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form label>span{font-weight:700}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form label :is(input,textarea){min-width:0;max-width:100%;width:100%;min-height:48px;box-sizing:border-box;margin:0;padding:.8rem .9rem;border:1px solid #70868a;border-radius:0;background:#fffdf7;color:#243b42;font:inherit;line-height:1.5}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form label textarea{min-height:12em;resize:vertical}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form>.small-note{min-width:0;max-width:100%;margin:0;font-size:.875rem;line-height:1.65;color:var(--pc-muted);overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form>button{min-width:44px;max-width:100%;min-height:48px;width:fit-content;margin:0;padding:.85rem 1.25rem;border:0;border-radius:0;background:var(--accent);color:var(--accent-text);font:inherit;font-weight:750;line-height:1.4;white-space:normal;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form :is(input,textarea,button):focus-visible{outline:3px solid var(--pc-ink);outline-offset:4px}
[data-builder-block][data-layout="section-form-studio-enquiry-wall"] .contact-shell>div:first-child{padding-block-start:1rem;border-block-start:5px solid var(--accent)}
[data-builder-block][data-layout="section-form-correspondence-sheet"] .contact-shell{max-width:58rem;margin:auto;padding:clamp(1rem,3vw,3rem);background:var(--pc-panel);border-block:6px solid var(--pc-ink)}
[data-builder-block][data-layout="section-form-correspondence-sheet"] h2{font-size:clamp(1.75rem,3.3vw,2.75rem);max-width:26ch}
[data-builder-block][data-layout="section-form-correspondence-sheet"] .contact-form{padding:0;background:transparent;border:0}
[data-builder-block][data-layout="section-form-correspondence-sheet"] .contact-form label>span{font-size:.8rem;letter-spacing:.1em;text-transform:uppercase}
[data-builder-block][data-layout="section-form-correspondence-sheet"] .contact-form label :is(input,textarea){border:0;border-block-end:1px solid var(--pc-rule);background:transparent;color:var(--pc-ink);padding:.7rem .1rem}
[data-builder-block]:is([data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"]) .builder-structured-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;min-width:0;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"]) .builder-structured-list>.builder-entry{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;align-content:start;width:auto;max-width:100%;min-width:0;margin:0;padding:1.5rem;border:1px solid var(--pc-rule);border-radius:0;background:var(--pc-panel);color:inherit;box-shadow:none;overflow:visible}
[data-builder-block]:is([data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"]) blockquote{min-width:0;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"]) blockquote p{max-width:none;margin:0;font-size:1.5rem;font-weight:650;line-height:1.4;letter-spacing:-.02em;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"]) figcaption{display:grid;gap:.35rem;min-width:0;font-size:.875rem;line-height:1.5;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"]) figcaption strong{font-size:1rem;font-weight:750}
[data-builder-block]:is([data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"]) figcaption span{color:var(--pc-muted)}
[data-builder-block]:is([data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"]) .builder-entry-image{display:block;width:100%;max-width:100%;height:auto;aspect-ratio:auto;object-fit:contain;margin:0;border-radius:0;box-shadow:none}
[data-builder-block][data-layout="section-testimonials-illustrated-principle-notes"] .builder-entry{text-align:center}
[data-builder-block][data-layout="section-testimonials-illustrated-principle-notes"] .builder-entry-image{width:12rem;justify-self:center;grid-row:1;padding:.5rem;background:var(--pc-paper)}
[data-builder-block][data-layout="section-testimonials-illustrated-principle-notes"] blockquote{grid-row:2}
[data-builder-block][data-layout="section-testimonials-illustrated-principle-notes"] figcaption{grid-row:3;padding-block-start:1.25rem;border-block-start:1px solid var(--pc-rule)}
[data-builder-block][data-layout="section-testimonials-illustrated-principle-notes"] .builder-entry:not(:has(>.builder-entry-image)) blockquote{grid-row:1}
[data-builder-block][data-layout="section-testimonials-illustrated-principle-notes"] .builder-entry:not(:has(>.builder-entry-image)) figcaption{grid-row:2}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] .builder-structured-list>.builder-entry{position:relative;grid-template-columns:minmax(0,1fr) auto;border:0;border-block-start:2px solid var(--pc-ink);padding:1.5rem 0 2rem;background:transparent}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] figcaption{grid-column:1;grid-row:1;align-self:center}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] .builder-entry-image{grid-column:2;grid-row:1;width:5rem;max-width:20vw}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] blockquote{position:relative;grid-column:1/-1;grid-row:2;padding-inline-start:2.5rem}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] blockquote::before{content:"“";position:absolute;inset-inline-start:0;inset-block-start:-.1em;font-size:4rem;line-height:1;color:var(--pc-ink)}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] blockquote p{font-size:clamp(1.75rem,4vw,3rem);font-weight:500;line-height:1.23;letter-spacing:-.035em;max-width:34ch}
[data-builder-block]:is([data-layout="section-features-opening-brief-checks"],[data-layout="section-features-editorial-preparation-notes"]) .feature-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;min-width:0;margin:0;padding:0;list-style:none}
[data-builder-block]:is([data-layout="section-features-opening-brief-checks"],[data-layout="section-features-editorial-preparation-notes"]) .feature-list>li{display:block;width:auto;max-width:100%;min-width:0;margin:0;padding:1.5rem;background:var(--pc-panel);border:1px solid var(--pc-rule);border-radius:0;font-size:1.125rem;line-height:1.7;color:var(--pc-ink);overflow-wrap:anywhere}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list>li:first-child{padding:1.5rem 0;background:transparent;border:0;border-block-start:5px solid var(--accent);font-size:clamp(1.5rem,3vw,2.25rem);font-weight:650;line-height:1.35;letter-spacing:-.025em}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list>li:not(:first-child){border:0;border-inline-start:3px solid var(--accent)}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] .feature-list>li{position:relative;padding:2rem 1.75rem;border:0;border-block-start:3px solid var(--pc-ink)}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] .feature-list>li::first-line{font-weight:750;color:var(--pc-ink)}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] .feature-list>li::after{content:"";position:absolute;inset-inline-end:0;inset-block-end:0;width:1rem;height:1rem;border-inline-end:1rem solid var(--pc-paper);border-block-start:1rem solid var(--pc-rule);pointer-events:none}
@container professional-conversations (min-width:54em){
[data-builder-block][data-layout="section-cta-enquiry-doorway"]>.shell:has(.builder-cta-button){grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:0}
[data-builder-block][data-layout="section-cta-enquiry-doorway"] .builder-block-copy{padding:2rem 3rem 2rem 0}
[data-builder-block][data-layout="section-cta-enquiry-doorway"] h2{font-size:clamp(2.75rem,5vw,4.25rem);max-width:16ch}
[data-builder-block][data-layout="section-cta-enquiry-doorway"] .builder-cta-button{flex-direction:column;justify-content:space-between;align-items:start;padding:2.25rem;font-size:clamp(1.5rem,3vw,2.25rem);letter-spacing:-.025em}
[data-builder-block][data-layout="section-cta-enquiry-doorway"] .builder-cta-button::after{align-self:end;font-size:3em}
[data-builder-block][data-layout="section-cta-occasion-centre-stage"]>.shell{padding-block:4rem}
[data-builder-block][data-layout="section-cta-occasion-centre-stage"] h2{font-size:clamp(3rem,6.5vw,5.25rem);max-width:16ch}
[data-builder-block][data-layout="section-cta-occasion-centre-stage"]>.shell::before,[data-builder-block][data-layout="section-cta-occasion-centre-stage"]>.shell::after{content:"";position:absolute;width:2rem;height:6rem;inset-block-start:calc(50% - 3rem);border-block:3px solid var(--accent);pointer-events:none}
[data-builder-block][data-layout="section-cta-occasion-centre-stage"]>.shell::before{inset-inline-start:0;border-inline-start:3px solid var(--accent)}
[data-builder-block][data-layout="section-cta-occasion-centre-stage"]>.shell::after{inset-inline-end:0;border-inline-end:3px solid var(--accent)}
[data-builder-block][data-layout="section-form-studio-enquiry-wall"] .contact-shell{grid-template-columns:minmax(0,1fr) minmax(0,1.3fr);gap:4rem;align-items:start}
[data-builder-block][data-layout="section-form-studio-enquiry-wall"] h2{font-size:clamp(3rem,5.5vw,4.5rem);max-width:12ch}
[data-builder-block][data-layout="section-form-studio-enquiry-wall"] .contact-shell>div:first-child>.content-copy{max-width:38ch;font-size:1.125rem}
[data-builder-block][data-layout="section-form-studio-enquiry-wall"] .contact-form{padding:2rem}
[data-builder-block][data-layout="section-form-correspondence-sheet"] .contact-form{grid-template-columns:repeat(2,minmax(0,1fr));gap:1.5rem 2.5rem}
[data-builder-block][data-layout="section-form-correspondence-sheet"] label:has(input[name="phone"]),[data-builder-block][data-layout="section-form-correspondence-sheet"] label:has(textarea){grid-column:1/-1}
[data-builder-block][data-layout="section-form-correspondence-sheet"] .contact-form>.small-note{grid-column:1;align-self:end}
[data-builder-block][data-layout="section-form-correspondence-sheet"] .contact-form>button{grid-column:2;align-self:end;justify-self:end}
[data-builder-block][data-layout="section-testimonials-illustrated-principle-notes"] .builder-structured-list.row{grid-template-columns:repeat(3,minmax(0,1fr));gap:1.5rem}
[data-builder-block][data-layout="section-testimonials-illustrated-principle-notes"] .builder-entry:only-child{grid-column:1/-1;max-width:40rem;justify-self:center}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] .builder-structured-list>.builder-entry{padding-block-end:2.5rem}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] blockquote{padding-inline-start:5rem}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] blockquote::before{font-size:7rem}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(2)){grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);column-gap:4rem;row-gap:1rem}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(2))>li:first-child{grid-column:1;grid-row:1/var(--pc-check-end,4);font-size:clamp(2rem,3.7vw,3rem)}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list>li:not(:first-child){grid-column:2}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] .feature-list.row{grid-template-columns:repeat(2,minmax(0,1fr));gap:1.5rem}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] .feature-list>li{padding:2.25rem 2rem;font-size:1.25rem;line-height:1.75}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] .feature-list>li:only-child{grid-column:1/-1;max-width:48rem}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] .feature-list:has(>li:nth-child(3):last-child){grid-template-columns:repeat(3,minmax(0,1fr));gap:clamp(.8rem,2cqi,1.5rem)}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] .feature-list:has(>li:nth-child(3):last-child)>li{padding:1.75rem clamp(.85rem,2cqi,1.5rem);font-size:1.1rem;line-height:1.6}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(2):last-child){--pc-check-end:2}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(3):last-child){--pc-check-end:3}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(4):last-child){--pc-check-end:4}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(5):last-child){--pc-check-end:5}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(6):last-child){--pc-check-end:6}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(7):last-child){--pc-check-end:7}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(8):last-child){--pc-check-end:8}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(9):last-child){--pc-check-end:9}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(10):last-child){--pc-check-end:10}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(11):last-child){--pc-check-end:11}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list:has(>li:nth-child(12):last-child){--pc-check-end:12}
}
@container professional-conversations (max-width:24em){
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"],[data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"],[data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"],[data-layout="section-features-opening-brief-checks"],[data-layout="section-features-editorial-preparation-notes"]) h2{font-size:max(1rem,8cqi);max-width:none}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"]) .content-copy,[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-shell>div:first-child>.content-copy{font-size:1rem}
[data-builder-block]:is([data-layout="section-cta-enquiry-doorway"],[data-layout="section-cta-occasion-centre-stage"]) .builder-cta-button{font-size:1rem;padding:1rem .5rem;gap:.5rem}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form{padding:1rem .5rem}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form label :is(input,textarea){padding:.75rem .4rem}
[data-builder-block]:is([data-layout="section-form-studio-enquiry-wall"],[data-layout="section-form-correspondence-sheet"]) .contact-form>button{padding:.85rem .4rem}
[data-builder-block][data-layout="section-form-correspondence-sheet"] .contact-shell{padding:1rem .5rem}
[data-builder-block][data-layout="section-form-correspondence-sheet"] .contact-form{padding:0}
[data-builder-block]:is([data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"]) .builder-structured-list>.builder-entry{padding:1rem .5rem}
[data-builder-block]:is([data-layout="section-testimonials-illustrated-principle-notes"],[data-layout="section-testimonials-source-headed-quotations"]) blockquote p{font-size:max(1rem,6cqi)}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] .builder-structured-list>.builder-entry{grid-template-columns:minmax(0,1fr);padding-inline:0}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] .builder-entry-image{grid-column:1;grid-row:2;max-width:100%;width:5rem}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] blockquote{grid-row:3;padding-inline-start:1.25rem}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] .builder-entry:not(:has(>.builder-entry-image)) blockquote{grid-row:2}
[data-builder-block][data-layout="section-testimonials-source-headed-quotations"] blockquote::before{font-size:2rem}
[data-builder-block]:is([data-layout="section-features-opening-brief-checks"],[data-layout="section-features-editorial-preparation-notes"]) .feature-list>li{padding:1rem .5rem;font-size:1rem}
[data-builder-block][data-layout="section-features-opening-brief-checks"] .feature-list>li:first-child{font-size:max(1rem,7cqi)}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] .feature-list>li{padding-block-end:1.5rem}
}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] h2{font-family:var(--sc-text-heading-family,Georgia,serif);font-weight:400;letter-spacing:-.04em;line-height:1.08;text-wrap:balance;font-size:var(--sc-text-heading-size,clamp(1.4rem,1.1rem + 2.6cqi,3.8rem))}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"]:not([data-tone="tint"]):not([data-tone="dark"]){--pc-paper:#fffdf8;--pc-ink:#142541;--pc-rule:#baac94;--pc-panel:#f5efe1}
[data-builder-block][data-layout="section-features-editorial-preparation-notes"] .feature-list>li{border-block-start:3px double var(--pc-ink)}
CSS;
    }
}
