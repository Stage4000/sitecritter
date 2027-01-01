<?php
declare(strict_types=1);

namespace App\Services\BuilderSectionStyles;

/** Menu, stay, and gathering compositions with editable native content. */
final class HospitalityEditions
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"],[data-layout="section-gallery-stay-room-contact-rail"],[data-layout="section-gallery-supper-worktop-image-docket"],[data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-faq-group-table-booking-register"],[data-layout="section-features-dining-request-table-flags"],[data-layout="section-facts-breakfast-service-dialboard"],[data-layout="section-process-event-room-reset-workorder"],[data-layout="section-cta-shared-table-correspondence"]){--hv-bg:#f2ece2;--hv-pane:#fffaf2;--hv-ink:#302d29;--hv-line:#735949;--hv-tint:#eadcc8;--hv-inv:#fffcf1;--builder-ink:var(--hv-ink);background:var(--hv-bg);color:var(--hv-ink);container:hospitality/inline-size;padding-block:clamp(2.5rem,6vw,6rem)}
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"],[data-builder-block][data-layout="section-features-dining-request-table-flags"]{--hv-bg:#eaf0e5;--hv-pane:#fafff5;--hv-ink:#263c2e;--hv-line:#4e6d53;--hv-tint:#dce9d8}
[data-builder-block][data-layout="section-gallery-stay-room-contact-rail"],[data-builder-block][data-layout="section-facts-breakfast-service-dialboard"]{--hv-bg:#eaf0f5;--hv-pane:#f7fbff;--hv-ink:#273d59;--hv-line:#526d89;--hv-tint:#d4e0f0}
[data-builder-block][data-layout="section-gallery-supper-worktop-image-docket"],[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"]{--hv-bg:#f4eae7;--hv-pane:#fff9f6;--hv-ink:#412c29;--hv-line:#805b55;--hv-tint:#ead4cc}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"],[data-layout="section-gallery-stay-room-contact-rail"],[data-layout="section-gallery-supper-worktop-image-docket"],[data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-faq-group-table-booking-register"],[data-layout="section-features-dining-request-table-flags"],[data-layout="section-facts-breakfast-service-dialboard"],[data-layout="section-process-event-room-reset-workorder"],[data-layout="section-cta-shared-table-correspondence"])[data-tone="tint"]{--hv-bg:#eaf2f0;--hv-pane:#f8fffd;--hv-ink:#1e413b;--hv-line:#416b60;--hv-tint:#d8eae4}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"],[data-layout="section-gallery-stay-room-contact-rail"],[data-layout="section-gallery-supper-worktop-image-docket"],[data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-faq-group-table-booking-register"],[data-layout="section-features-dining-request-table-flags"],[data-layout="section-facts-breakfast-service-dialboard"],[data-layout="section-process-event-room-reset-workorder"],[data-layout="section-cta-shared-table-correspondence"])[data-tone="dark"]{--hv-bg:#222c2e;--hv-pane:#2c3a3b;--hv-ink:#fbf6e9;--hv-line:#acc8bb;--hv-tint:#3a514a;--hv-inv:#202b29}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"],[data-layout="section-gallery-stay-room-contact-rail"],[data-layout="section-gallery-supper-worktop-image-docket"],[data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-faq-group-table-booking-register"],[data-layout="section-features-dining-request-table-flags"],[data-layout="section-facts-breakfast-service-dialboard"],[data-layout="section-process-event-room-reset-workorder"],[data-layout="section-cta-shared-table-correspondence"])>.shell{max-width:71rem;margin-inline:auto;padding-inline:clamp(12px,4cqi,45px)}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"],[data-layout="section-gallery-stay-room-contact-rail"],[data-layout="section-gallery-supper-worktop-image-docket"],[data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-faq-group-table-booking-register"],[data-layout="section-features-dining-request-table-flags"],[data-layout="section-facts-breakfast-service-dialboard"],[data-layout="section-process-event-room-reset-workorder"],[data-layout="section-cta-shared-table-correspondence"]) h2{color:inherit;font-size:clamp(1.55rem,5.4cqi,4.2rem);line-height:1.07;letter-spacing:-.044em;font-weight:770;margin:0 0 clamp(1rem,3.4cqi,2.55rem)}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"],[data-layout="section-gallery-stay-room-contact-rail"],[data-layout="section-gallery-supper-worktop-image-docket"],[data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-faq-group-table-booking-register"],[data-layout="section-features-dining-request-table-flags"],[data-layout="section-facts-breakfast-service-dialboard"],[data-layout="section-process-event-room-reset-workorder"],[data-layout="section-cta-shared-table-correspondence"]) :is(h2,h3,li,span,strong,a,summary,p,.content-copy){min-width:0;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"]) .builder-pricing-list.row{grid-template-columns:minmax(0,1fr);gap:.7rem;margin-inline:0}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"]) .builder-price-card{min-width:0;width:auto;max-width:none;margin:0;padding:clamp(12px,2.5cqi,30px);color:inherit;background:var(--hv-pane);border:1px solid var(--hv-line);border-radius:0;box-shadow:none}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"]) .builder-price-card :is(h3,.content-copy,.builder-price-value,.builder-price-unit,.builder-price-badge){color:inherit;margin-block-start:0;max-width:none}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"]) .builder-price-value{font-size:clamp(1.25rem,3.8cqi,2.65rem);font-weight:760;line-height:1.12}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"]) .builder-price-badge{padding:.3rem .6rem;background:var(--hv-tint);color:var(--hv-ink);border-radius:0;overflow-wrap:anywhere;max-width:100%;white-space:normal}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"]) .builder-price-features{min-width:0;padding-inline-start:1rem;margin-block:.5rem}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"]) .builder-price-features>li{margin:.3rem 0;color:inherit}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"]) .builder-price-action,[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-entry-action,[data-builder-block][data-layout="section-cta-shared-table-correspondence"] .builder-cta-button{display:inline-flex;align-items:center;min-height:44px;width:auto;max-width:100%;box-sizing:border-box;white-space:normal;margin:.65rem 0 0;padding:.52rem .8rem;border:1px solid var(--hv-line);border-radius:0;background:var(--hv-tint);color:var(--hv-ink)}
[data-builder-block]:is([data-layout="section-pricing-cafe-counter-menu-folio"],[data-layout="section-pricing-tea-tasting-service-column"]) .builder-price-action:focus-visible,[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-entry-action:focus-visible,[data-builder-block][data-layout="section-cta-shared-table-correspondence"] .builder-cta-button:focus-visible,[data-builder-block][data-layout="section-faq-group-table-booking-register"] summary:focus-visible{outline:3px solid var(--hv-ink);outline-offset:4px}
/* Price the courses individually. Keep each price beside its unit and a long name on its own line. */
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-pricing-list.row{margin-block-start:clamp(1.5rem,4cqi,3rem);gap:clamp(.875rem,1.8cqi,1.5rem)}
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-price-card{position:relative;align-items:center;gap:.6rem;padding:clamp(min(1.125rem,4cqi),3cqi,2.5rem);text-align:center;border:1px solid var(--hv-line);border-radius:0}
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-price-card::before{content:"";display:block;align-self:center;inline-size:3.25rem;block-size:.375rem;border-block:1px solid var(--hv-line)}
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-price-card--featured{background:var(--hv-tint);border-block-end:.4rem solid var(--hv-line)}
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-price-card :is(h3,.builder-price-badge,.builder-price-unit,.builder-price-value){margin:0}
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-price-card .builder-price-badge{background:none;align-self:center;border:0;border-radius:0;letter-spacing:.05em;line-height:1.4;font-weight:720;font-size:.875rem;padding:.25rem 0}
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-price-card .builder-price-value{font-variant-numeric:tabular-nums;font-size:clamp(1.5rem,3.8cqi,2.375rem)}
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-price-card .content-copy{margin:.375rem 0 0;line-height:1.6}
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-price-card .builder-price-features{text-align:start;align-self:stretch}
[data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-price-card .builder-price-action{min-height:44px;display:inline-flex;align-items:center;justify-content:center}
[data-builder-block]:is([data-layout="section-pricing-tea-tasting-service-column"],[data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-process-event-room-reset-workorder"],[data-layout="section-faq-group-table-booking-register"]) h2{font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(1.5rem,5.2cqi,4rem));font-weight:500;line-height:1.08;text-wrap:balance}
[data-builder-block]:is([data-layout="section-pricing-tea-tasting-service-column"],[data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-process-event-room-reset-workorder"],[data-layout="section-faq-group-table-booking-register"]) :is(.builder-entry,.builder-price-card) h3{font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(1.25rem,3cqi,2.25rem));font-weight:500;letter-spacing:-.035em;line-height:1.14}
[data-builder-block]:is([data-layout="section-pricing-tea-tasting-service-column"],[data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-process-event-room-reset-workorder"],[data-layout="section-faq-group-table-booking-register"]) .content-copy{font-size:1rem;line-height:1.65}
[data-builder-block]:is([data-layout="section-gallery-stay-room-contact-rail"],[data-layout="section-gallery-supper-worktop-image-docket"]) .gallery-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:clamp(.6rem,2cqi,1.4rem);margin:0}
[data-builder-block]:is([data-layout="section-gallery-stay-room-contact-rail"],[data-layout="section-gallery-supper-worktop-image-docket"]) .gallery-grid>*{min-width:0;width:auto;margin:0}
[data-builder-block]:is([data-layout="section-gallery-stay-room-contact-rail"],[data-layout="section-gallery-supper-worktop-image-docket"]) .gallery-grid img{display:block;min-width:0;width:100%;max-width:100%;height:auto;aspect-ratio:auto;object-fit:contain;border-radius:0}
[data-builder-block][data-layout="section-gallery-stay-room-contact-rail"] .gallery-grid>*{border:1px solid var(--hv-line);background:var(--hv-pane);padding:clamp(6px,1.3cqi,16px)}
[data-builder-block][data-layout="section-gallery-supper-worktop-image-docket"] .gallery-grid{counter-reset:folio}
[data-builder-block][data-layout="section-gallery-supper-worktop-image-docket"] .gallery-grid>*{counter-increment:folio;border:1px solid var(--hv-line);background:var(--hv-pane);padding:clamp(8px,1.9cqi,20px)}
[data-builder-block][data-layout="section-gallery-supper-worktop-image-docket"] .gallery-grid>*::after{content:counter(folio,decimal-leading-zero);display:block;margin-top:.35rem;color:var(--hv-ink);font-size:1rem;font-weight:700}
[data-builder-block]:is([data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-process-event-room-reset-workorder"]) .builder-structured-list.row{display:grid;grid-template-columns:minmax(0,1fr);margin-inline:0;gap:.85rem;padding:0}
[data-builder-block]:is([data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-process-event-room-reset-workorder"]) .builder-structured-list>.builder-entry{min-width:0;width:auto;max-width:none;margin:0;padding:0;border:0;border-radius:0;background:var(--hv-pane);color:inherit;box-shadow:none}
[data-builder-block]:is([data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-process-event-room-reset-workorder"]) .builder-entry-copy{min-width:0;padding:clamp(12px,2.6cqi,28px)}
[data-builder-block]:is([data-layout="section-cards-guesthouse-extra-folders"],[data-layout="section-process-event-room-reset-workorder"]) .builder-entry-copy :is(h3,.content-copy){margin:.3rem 0 0;max-width:none;color:inherit}
[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-structured-list>.builder-entry{display:flex;flex-direction:column;border:1px solid var(--hv-line);border-block-end:.3rem solid var(--hv-line)}
[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-entry .builder-entry-copy{flex:1;display:flex;flex-direction:column;align-items:start;gap:.75rem;padding:clamp(1.125rem,3.6cqi,3rem)}
[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-entry-copy::before{content:"";display:block;inline-size:3.25rem;block-size:.375rem;border-block:1px solid var(--hv-line)}
[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-entry-copy .content-copy{margin:0 0 .75rem;flex:1}
[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-entry-action{min-block-size:44px;margin:0;padding:.625rem .125rem;border:0;border-block-end:1px solid currentColor;border-radius:0;background:none;color:inherit;font-weight:700}
[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-entry-action:hover{text-decoration:underline;text-underline-offset:.2em}
[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-entry-image{display:block;width:100%;max-width:100%;height:auto;min-width:0;aspect-ratio:auto;object-fit:contain;border-radius:0;margin:0}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] .builder-faq-entries.row{display:grid;gap:0;margin:0;border-inline-start:.4rem solid var(--hv-line);background:var(--hv-pane)}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] .builder-faq-entries>details{min-width:0;width:auto;margin:0;padding:clamp(10px,2.5cqi,24px);border:0;border-radius:0;border-block-end:1px solid var(--hv-line);color:inherit;background:none}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] summary{display:list-item;cursor:pointer;min-height:44px;line-height:1.45;padding-block:.6rem;color:inherit;font-weight:730}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] summary:hover{text-decoration:underline;text-underline-offset:.2em}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] details[open] summary{color:inherit}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] details>.content-copy{max-width:63ch;margin:.35rem 0 0;padding:.15rem 0;color:inherit;font-size:1rem;line-height:1.6}
[data-builder-block][data-layout="section-features-dining-request-table-flags"] .feature-list.row{display:grid;grid-template-columns:minmax(0,1fr);margin-inline:0;gap:.75rem;padding:0;list-style:none}
[data-builder-block][data-layout="section-features-dining-request-table-flags"] .feature-list>li{width:auto;margin:0;padding:clamp(12px,3cqi,32px);border:0;border-block-start:.35rem solid var(--hv-line);border-radius:0;background:var(--hv-pane);color:inherit}
[data-builder-block][data-layout="section-features-dining-request-table-flags"] .feature-list>li strong{display:block;color:inherit;margin-block-end:.65rem}
[data-builder-block][data-layout="section-facts-breakfast-service-dialboard"] .builder-fact-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:0;margin:0;list-style:none}
[data-builder-block][data-layout="section-facts-breakfast-service-dialboard"] .builder-fact-list>li{width:auto;margin:0;padding:clamp(12px,3cqi,28px);border:0;border-block-start:1px solid var(--hv-line);border-radius:0;background:none;color:inherit}
[data-builder-block][data-layout="section-facts-breakfast-service-dialboard"] .builder-fact-list>li::before{content:"";display:block;width:1.05rem;height:1.05rem;border:3px solid var(--hv-line);border-radius:50%;margin-block-end:.7rem}
[data-builder-block][data-layout="section-facts-breakfast-service-dialboard"] .builder-fact-list>li strong{font-size:clamp(1.04rem,2.9cqi,1.6rem);line-height:1.28;color:inherit}
[data-builder-block][data-layout="section-facts-breakfast-service-dialboard"] .builder-fact-list>li span{color:inherit;font-weight:680}
[data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list.row{gap:0;border-block:3px double var(--hv-line)}
[data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list>.builder-entry{align-items:stretch;gap:0;flex-direction:column;border-block-end:1px solid var(--hv-line)}
[data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list>.builder-entry::before{align-self:flex-start;min-inline-size:0;margin:.25rem 0 0 1.25rem;flex:0 0 auto;color:var(--hv-line);background:none;font-family:var(--sc-text-heading-family,Georgia,serif);font-variant-numeric:tabular-nums;font-size:1.875rem;font-weight:500;padding:.4rem 0;border-block-end:2px solid}
[data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-entry-copy{flex:1;line-height:1.6;padding:1.25rem}
[data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-entry-copy .content-copy{max-width:53ch}
[data-builder-block][data-layout="section-cta-shared-table-correspondence"]>.shell{box-sizing:border-box;width:min(90%,64rem);padding:clamp(13px,4cqi,52px);border-inline-start:.65rem double var(--hv-line);background:var(--hv-pane);gap:.6rem}
[data-builder-block][data-layout="section-cta-shared-table-correspondence"] .content-copy{color:inherit}
[data-builder-block][data-layout="section-cta-shared-table-correspondence"] .builder-cta-button{background:var(--hv-ink);color:var(--hv-inv);padding:.65rem 1rem}
@container hospitality (min-width:46em){
 [data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-pricing-list.row,[data-builder-block][data-layout="section-features-dining-request-table-flags"] .feature-list.row,[data-builder-block][data-layout="section-facts-breakfast-service-dialboard"] .builder-fact-list.row{grid-template-columns:repeat(3,minmax(0,1fr))}
 [data-builder-block][data-layout="section-facts-breakfast-service-dialboard"] .builder-fact-list>li:last-child:nth-child(3n+1){grid-column:1/-1}
 [data-builder-block][data-layout="section-facts-breakfast-service-dialboard"] .builder-fact-list>li:last-child:nth-child(3n+2){grid-column:2/-1}
 [data-builder-block][data-layout="section-pricing-tea-tasting-service-column"] .builder-price-card .builder-price-action{margin-block-start:auto}
 [data-builder-block][data-layout="section-gallery-stay-room-contact-rail"] .gallery-grid{grid-template-columns:minmax(0,8fr) minmax(0,4fr);align-items:start}
 [data-builder-block][data-layout="section-gallery-stay-room-contact-rail"] .gallery-grid>*:first-child{grid-row:span 2}
 [data-builder-block][data-layout="section-gallery-supper-worktop-image-docket"] .gallery-grid,[data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-structured-list.row{grid-template-columns:repeat(2,minmax(0,1fr))}
 [data-builder-block][data-layout="section-cards-guesthouse-extra-folders"] .builder-structured-list>.builder-entry:last-child:nth-child(odd){grid-column:1/-1}
 [data-builder-block][data-layout="section-faq-group-table-booking-register"] details[open]{display:grid;grid-template-columns:minmax(0,4fr) minmax(0,7fr);gap:1.5rem}
 [data-builder-block][data-layout="section-features-dining-request-table-flags"] .feature-list>li:nth-child(even){border-block-start-style:double;border-block-start-width:.55rem}
 [data-builder-block][data-layout="section-facts-breakfast-service-dialboard"] .builder-fact-list>li{border-inline-end:1px solid var(--hv-line)}
 [data-builder-block][data-layout="section-facts-breakfast-service-dialboard"] .builder-fact-list>li:last-child{border-inline-end:0}
}
[data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list>.builder-entry:last-child{background:var(--hv-tint);}
@container hospitality (min-width:46em){
 [data-builder-block][data-layout="section-features-dining-request-table-flags"] .feature-list.row{border-block-start:2px solid var(--hv-line);padding-block-start:1rem;align-items:start}
 [data-builder-block][data-layout="section-features-dining-request-table-flags"] .feature-list>li:nth-child(3n+2){margin-block-start:clamp(.75rem,3cqi,2.75rem)}
 [data-builder-block][data-layout="section-features-dining-request-table-flags"] .feature-list>li:nth-child(3n){margin-block-start:clamp(1.5rem,6cqi,5.5rem)}
 [data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list.row{grid-template-columns:repeat(2,minmax(0,1fr))}
 [data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list>.builder-entry{border-inline-end:1px solid var(--hv-line);padding-block:12px}
 [data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list>.builder-entry:nth-child(2n){border-inline-end:0}
 [data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list>.builder-entry:last-child:nth-child(odd){grid-column:1/-1;border-inline-end:0}
}
@container hospitality (min-width:62em){
 [data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list.row:has(>.builder-entry:first-child:nth-last-child(3n)){grid-template-columns:repeat(3,minmax(0,1fr))}
 [data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list:has(>.builder-entry:first-child:nth-last-child(3n))>.builder-entry:not(:nth-child(3n)){border-inline-end:1px solid var(--hv-line)}
 [data-builder-block][data-layout="section-process-event-room-reset-workorder"] .builder-structured-list:has(>.builder-entry:first-child:nth-last-child(3n))>.builder-entry:nth-child(3n){grid-column:auto;border-inline-end:0}
}
/* Set the item's name and amount on one baseline. The unit belongs below the amount. */
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"]>.shell>h2{margin-block-end:.45em;font-size:var(--sc-text-heading-size,clamp(1.7rem,5cqi,3.6rem));text-wrap:balance}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"]>.shell>.content-copy{margin:0;max-width:41ch;color:inherit;line-height:1.6}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-pricing-list.row{gap:0;margin-block-start:1.5rem;border-block:4px double var(--hv-line)}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card{display:block;border:0;padding:clamp(1rem,2.4cqi,1.85rem);background:var(--hv-pane)}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card+.builder-price-card{border-block-start:1px solid var(--hv-line)}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card--featured{background:var(--hv-tint)}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card h3{margin:0 0 .35rem;line-height:1.25;font-size:clamp(1.2rem,2.4cqi,1.65rem);letter-spacing:-.025em}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card .builder-price-value{display:inline;margin:0;font-size:clamp(1.28rem,2.6cqi,1.8rem);font-variant-numeric:tabular-nums}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card .builder-price-unit{display:inline;margin:0 0 0 .38em;line-height:1.4}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card .builder-price-badge{width:fit-content;justify-self:start;margin:0 0 .65rem}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card .content-copy{margin:.55rem 0 0;line-height:1.55}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-features{display:flex;flex-wrap:wrap;gap:.3rem 1.65rem;margin:.65rem 0 0;padding-inline-start:1.1rem;font-size:.94rem}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-features>li{margin:0}
[data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-features>li::marker{color:var(--hv-line)}
@container hospitality (min-width:36em){
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card{display:grid;grid-template-columns:minmax(0,1fr) fit-content(28%);column-gap:1rem;align-items:baseline}
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card:has(>.builder-price-badge){--menu-line:2}
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card>*{grid-column:1/-1}
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card h3{grid-column:1;grid-row:var(--menu-line,1);display:flex;align-items:baseline;gap:.6em}
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card h3::after{content:"";flex:auto;border-block-end:2px dotted var(--hv-line)}
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card .builder-price-value{grid-column:2;grid-row:var(--menu-line,1);text-align:end}
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card .builder-price-unit{grid-column:2;grid-row:calc(var(--menu-line,1) + 1);text-align:end;margin:0}
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card .content-copy{grid-column:1;margin:0}
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"] .builder-price-card .builder-price-action{justify-self:start}
}
@container hospitality (min-width:60em){
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"]>.shell:has(>h2){display:grid;grid-template-columns:minmax(0,4fr) minmax(0,7fr);grid-template-rows:auto 1fr;column-gap:5cqi;align-items:start}
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"]>.shell>h2::before{content:"";display:block;width:2.2em;height:.7em;margin-bottom:.55em;background:repeating-linear-gradient(115deg,var(--hv-line) 0 .09em,transparent .1em .3em);clip-path:ellipse(50% 50%)}
 [data-builder-block][data-layout="section-pricing-cafe-counter-menu-folio"]>.shell:has(>h2)>.builder-pricing-list.row{grid-area:1/2/span 2/3;margin-block-start:0}
}
/* The whole row opens the answer, including the indicator. */
[data-builder-block][data-layout="section-faq-group-table-booking-register"][data-tone="tint"]{--hv-bg:#fffaf4;--hv-pane:#f7e9df;--hv-ink:#452727;--hv-line:#a86e5d}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] h2{font-family:var(--sc-text-heading-family,Georgia,serif);font-size:var(--sc-text-heading-size,clamp(2rem,4.6cqi,3.75rem));font-weight:400;line-height:1.07;letter-spacing:-.038em;max-width:20ch;text-wrap:balance}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] .builder-faq-entries.row{border:0;border-block-start:1px solid var(--hv-line);background:none}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] .builder-faq-entries>details{padding:0;display:block}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] .builder-faq-entries>details[open]{background:var(--hv-pane)}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] summary{list-style:none;display:flex;gap:1rem;justify-content:space-between;align-items:center;padding:1.35rem min(1rem,4cqi);font-size:clamp(1rem,1.7cqi,1.24rem);line-height:1.45;cursor:pointer}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] summary::-webkit-details-marker{display:none}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] summary::after{content:"";flex:none;inline-size:.68em;block-size:.68em;border:solid currentColor;border-width:0 2px 2px 0;transform:rotate(45deg) translateY(-.22em)}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] details[open] summary::after{transform:rotate(225deg) translateY(-.17em)}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] summary:focus-visible{outline:3px solid currentColor;outline-offset:-4px}
[data-builder-block][data-layout="section-faq-group-table-booking-register"] details>.content-copy{font-size:1rem;line-height:1.75;margin:0;padding:0 min(1rem,4cqi) 1.4rem;max-width:55ch}
@container hospitality (min-width:57em){
 [data-builder-block][data-layout="section-faq-group-table-booking-register"]>.shell:has(h2){display:grid;grid-template-columns:minmax(0,4fr) minmax(0,6fr);gap:clamp(2rem,5cqi,5rem)}
 [data-builder-block][data-layout="section-faq-group-table-booking-register"] h2{margin:0}
}
CSS;
    }
}
