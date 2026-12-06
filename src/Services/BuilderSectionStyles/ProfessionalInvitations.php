<?php
declare(strict_types=1);
namespace App\Services\BuilderSectionStyles;

/** Eight original professional invitation and principle compositions. */
final class ProfessionalInvitations
{
    public static function css(): string
    {
        return <<<'CSS'
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"],[data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"],[data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]){--pi-paper:#f5f1e8;--pi-ink:#263b42;--pi-muted:#4d5e62;--pi-rule:#acbbb7;--pi-panel:#fffdf7;--builder-ink:var(--pi-ink);--muted:var(--pi-muted);background:var(--pi-paper);color:var(--pi-ink);container-type:inline-size;container-name:professional-invitations;padding-block:clamp(2.5rem,6vw,5rem)}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"],[data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"],[data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"])[data-tone="tint"]{--pi-paper:#e7eeeb;--pi-panel:#f4f8f0}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"],[data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"],[data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"])[data-tone="dark"]{--pi-paper:#1b3039;--pi-ink:#f5f1e5;--pi-muted:#cedbd5;--pi-rule:#78918c;--pi-panel:#29424b}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"],[data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"],[data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"])>.shell{max-width:76rem;margin:auto;padding-inline:clamp(1rem,4vw,3rem)}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"],[data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"],[data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) h2{max-width:24ch;margin:0 0 1.75rem;font-size:clamp(2rem,4.5vw,3.5rem);font-weight:750;line-height:1.08;letter-spacing:-.045em;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"]) .builder-structured-list.row{display:grid;grid-template-columns:minmax(0,1fr);gap:2rem;margin:0;padding:0;min-width:0}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"]) .builder-structured-list>.builder-entry{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;width:auto;max-width:100%;min-width:0;margin:0;padding:0;border:0;border-radius:0;background:transparent;color:inherit;box-shadow:none;overflow:visible}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"]) blockquote{min-width:0;max-width:100%;margin:0;padding:0}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"]) blockquote p{max-width:none;margin:0;font-size:clamp(1.5rem,3vw,2.5rem);font-weight:650;line-height:1.25;letter-spacing:-.03em;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"]) figcaption{display:grid;gap:.35rem;min-width:0;max-width:100%;font-size:.875rem;line-height:1.5;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"]) figcaption strong{font-size:1rem;font-weight:750}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"]) figcaption span{color:var(--pi-muted)}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"]) .builder-entry-image{display:block;width:100%;max-width:100%;height:auto;aspect-ratio:auto;object-fit:contain;margin:0;border-radius:0;box-shadow:none}
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] .builder-structured-list>.builder-entry{padding-block-end:1.5rem;border-block-end:1px solid var(--pi-rule)}
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] blockquote{grid-row:1}
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] .builder-entry-image{grid-row:2}
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] figcaption{grid-row:3;padding-block-start:1rem;border-block-start:4px solid var(--accent)}
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] .builder-structured-list>.builder-entry:not(:has(>.builder-entry-image)) figcaption{grid-row:2}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] .builder-structured-list>.builder-entry{gap:0;background:var(--pi-panel)}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] .builder-entry-image{grid-column:1;grid-row:1;align-self:stretch;object-fit:cover;min-height:17rem}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] blockquote{grid-column:1;grid-row:1;position:relative;align-self:center;margin:1.5rem;padding:1.5rem;background:var(--pi-panel);border-inline-start:4px solid var(--accent)}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] blockquote p{font-size:clamp(1.5rem,2.8vw,2rem);line-height:1.3}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] figcaption{grid-column:1;grid-row:2;padding:1.25rem 1.5rem;border-block-end:1px solid var(--pi-rule)}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] .builder-structured-list>.builder-entry:not(:has(>.builder-entry-image)) blockquote{margin:0;border-block-start:4px solid var(--accent);border-inline-start:0;padding:2rem}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] .builder-structured-list>.builder-entry{padding:1.5rem;background:var(--pi-panel);border-block-start:4px solid var(--accent)}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] figcaption{grid-column:1;grid-row:1}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] blockquote{grid-column:1;grid-row:2}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] .builder-entry-image{grid-column:1;grid-row:3;width:6rem}
[data-builder-block]:is([data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"])>.shell{display:grid;grid-template-columns:minmax(0,1fr);gap:1.5rem;align-items:start;justify-items:stretch}
[data-builder-block]:is([data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"]) .builder-block-copy{min-width:0}
[data-builder-block]:is([data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"]) .content-copy{max-width:60ch;margin:0;font-size:1.125rem;line-height:1.7;color:var(--pi-muted);overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"]) .builder-cta-button{display:inline-flex;justify-content:center;align-items:center;min-width:44px;min-height:48px;max-width:100%;width:fit-content;margin:0;padding:1rem 1.5rem;border:0;border-radius:0;background:var(--accent);color:var(--accent-text);font-size:1rem;font-weight:750;line-height:1.4;text-decoration:none;white-space:normal;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"]) .builder-cta-button:focus-visible{outline:3px solid var(--pi-ink);outline-offset:5px}
[data-builder-block][data-layout="section-cta-consultation-statement"] h2{font-size:1.25rem;line-height:1.35;letter-spacing:0;max-width:20ch}
[data-builder-block][data-layout="section-cta-consultation-statement"] .content-copy{font-size:clamp(1.5rem,3.3vw,2.75rem);font-weight:550;line-height:1.28;letter-spacing:-.03em;color:var(--pi-ink);max-width:34ch}
[data-builder-block][data-layout="section-cta-title-led-invitation"]>.shell{border-block-start:5px solid var(--accent);padding-block-start:2rem}
[data-builder-block][data-layout="section-cta-title-led-invitation"] h2{max-width:20ch}
[data-builder-block][data-layout="section-cta-enquiry-tab-header"]>.shell{padding:1.5rem;background:var(--pi-panel);border:1px solid var(--pi-rule)}
[data-builder-block][data-layout="section-cta-enquiry-tab-header"] h2{max-width:20ch}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-shell{display:grid;grid-template-columns:minmax(0,1fr);gap:2rem;max-width:none;min-width:0;margin:0}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-shell>div:first-child{min-width:0;max-width:none}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-shell>div:first-child>.content-copy{max-width:62ch;font-size:1rem;line-height:1.75;color:var(--pi-muted);overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-shell>div:first-child>.small-note{font-size:.875rem;line-height:1.6;color:var(--pi-muted);overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form{display:grid;grid-template-columns:minmax(0,1fr);gap:1.25rem;min-width:0;max-width:100%;margin:0;padding:1.5rem;background:var(--pi-panel);border:1px solid var(--pi-rule);border-radius:0;box-shadow:none}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form label{display:grid;grid-template-columns:minmax(0,1fr);align-content:start;gap:.5rem;min-width:0;max-width:100%;width:auto;margin:0;padding:0;font-size:1rem;line-height:1.5;color:var(--pi-ink)}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form label>span{font-weight:700}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form label :is(input,textarea){min-width:0;max-width:100%;width:100%;min-height:48px;box-sizing:border-box;margin:0;padding:.8rem .9rem;border:1px solid #71868a;border-radius:0;background:#fffdf7;color:#263b42;font:inherit;line-height:1.5}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form label textarea{min-height:12em;resize:vertical}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form>.small-note{min-width:0;max-width:100%;margin:0;font-size:.875rem;line-height:1.65;color:var(--pi-muted);overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form>button{min-width:44px;max-width:100%;min-height:48px;width:fit-content;margin:0;padding:.85rem 1.25rem;border:0;border-radius:0;background:var(--accent);color:var(--accent-text);font:inherit;font-weight:750;line-height:1.4;white-space:normal;overflow-wrap:anywhere}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form :is(input,textarea,button):focus-visible{outline:3px solid var(--pi-ink);outline-offset:4px}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] .contact-shell{max-width:58rem;margin:auto;gap:0}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] .contact-shell>div:first-child{display:contents}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] h2{grid-row:1;text-align:center;justify-self:center;max-width:20ch;margin:0 0 2rem}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] .contact-shell>div:first-child>.content-copy{grid-row:2;padding:1.5rem;background:var(--pi-panel);border:1px solid var(--pi-rule);border-block-end:0;max-width:none}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] .contact-form{grid-row:3;border-block-start:0}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] .contact-shell>div:first-child>.small-note{margin-block:1rem 0}
[data-builder-block][data-layout="section-form-brief-first-contact-spread"] .contact-shell>div:first-child>.content-copy{font-size:clamp(1.35rem,2.8vw,2rem);font-weight:550;line-height:1.4;letter-spacing:-.02em;color:var(--pi-ink)}
@container professional-invitations (min-width:54em){
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] .builder-structured-list>.builder-entry{grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);gap:1.5rem 3rem}
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] blockquote{grid-row:1;grid-column:1;align-self:center}
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] blockquote p{font-size:clamp(2rem,4.2vw,3.25rem);max-width:22ch}
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] .builder-entry-image{grid-row:1;grid-column:2}
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] figcaption{grid-row:2;grid-column:1/-1;grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:center}
[data-builder-block][data-layout="section-testimonials-statement-image-diptychs"] .builder-structured-list>.builder-entry:not(:has(>.builder-entry-image)) blockquote{grid-column:1/-1}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] .builder-structured-list.row{grid-template-columns:repeat(2,minmax(0,1fr));gap:2rem}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] .builder-structured-list>.builder-entry:only-child{grid-column:1/-1;max-width:48rem}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] .builder-structured-list.row{grid-template-columns:repeat(12,minmax(0,1fr));gap:1.75rem}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] .builder-structured-list>.builder-entry{grid-column:1/9;grid-template-columns:minmax(0,1fr) auto;gap:1.5rem;padding:2rem}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] .builder-structured-list>.builder-entry:nth-child(3n+2){grid-column:3/11}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] .builder-structured-list>.builder-entry:nth-child(3n){grid-column:5/13}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] .builder-entry-image{grid-column:2;grid-row:1;width:4rem}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] blockquote{grid-column:1/-1;grid-row:2}
[data-builder-block][data-layout="section-cta-consultation-statement"]>.shell{grid-template-columns:minmax(0,1fr) minmax(0,2.7fr);gap:2rem 4rem}
[data-builder-block][data-layout="section-cta-consultation-statement"] .builder-block-copy{display:contents}
[data-builder-block][data-layout="section-cta-consultation-statement"] h2{grid-column:1;grid-row:1;padding-block-start:.5rem;border-block-start:4px solid var(--accent)}
[data-builder-block][data-layout="section-cta-consultation-statement"] .content-copy{grid-column:2;grid-row:1;font-size:clamp(2rem,3.8vw,3rem)}
[data-builder-block][data-layout="section-cta-consultation-statement"] .builder-cta-button{grid-column:2;grid-row:2}
[data-builder-block][data-layout="section-cta-title-led-invitation"]>.shell{grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:2rem 3rem}
[data-builder-block][data-layout="section-cta-title-led-invitation"] .builder-block-copy{display:contents}
[data-builder-block][data-layout="section-cta-title-led-invitation"] h2{grid-column:1/-1;grid-row:1;font-size:clamp(3.5rem,7vw,5.5rem);max-width:20ch;margin:0}
[data-builder-block][data-layout="section-cta-title-led-invitation"] .content-copy{grid-column:1;grid-row:2}
[data-builder-block][data-layout="section-cta-title-led-invitation"] .builder-cta-button{grid-column:2;grid-row:2;justify-self:end;align-self:center}
[data-builder-block][data-layout="section-cta-enquiry-tab-header"]>.shell{grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:1.5rem 3rem;padding:3rem;position:relative}
[data-builder-block][data-layout="section-cta-enquiry-tab-header"] .builder-block-copy{display:contents}
[data-builder-block][data-layout="section-cta-enquiry-tab-header"] h2{grid-column:1;grid-row:1;margin:0}
[data-builder-block][data-layout="section-cta-enquiry-tab-header"] .content-copy{grid-column:1/-1;grid-row:2;max-width:68ch}
[data-builder-block][data-layout="section-cta-enquiry-tab-header"] .builder-cta-button{grid-column:2;grid-row:1;justify-self:end;margin-block-start:-4.5rem;position:relative;padding:1.5rem 2rem;border-block-end:5px solid var(--pi-ink)}
[data-builder-block][data-layout="section-cta-enquiry-tab-header"]>.shell:not(:has(.builder-cta-button)) h2{grid-column:1/-1}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] h2{font-size:clamp(3rem,6vw,4.5rem)}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] .contact-shell>div:first-child>.content-copy{padding:2rem 2rem 0}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] .contact-form{grid-template-columns:repeat(2,minmax(0,1fr));gap:1.5rem 2rem;padding:2rem}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] label:has(input[name="phone"]),[data-builder-block][data-layout="section-form-enquiry-pavilion"] label:has(textarea){grid-column:1/-1}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] .contact-form>.small-note{grid-column:1;align-self:end}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] .contact-form>button{grid-column:2;justify-self:end;align-self:end}
[data-builder-block][data-layout="section-form-brief-first-contact-spread"] .contact-shell{grid-template-columns:minmax(0,1fr) minmax(0,1.15fr);gap:1.75rem 4rem}
[data-builder-block][data-layout="section-form-brief-first-contact-spread"] .contact-shell>div:first-child{display:contents}
[data-builder-block][data-layout="section-form-brief-first-contact-spread"] h2{grid-column:1/-1;grid-row:1;max-width:none;margin:0;padding-block-end:1rem;border-block-end:4px solid var(--accent);font-size:1.25rem;letter-spacing:0;line-height:1.3}
[data-builder-block][data-layout="section-form-brief-first-contact-spread"] .contact-shell>div:first-child>.content-copy{grid-column:1;grid-row:2;font-size:clamp(1.7rem,3.3vw,2.6rem);line-height:1.3;max-width:26ch}
[data-builder-block][data-layout="section-form-brief-first-contact-spread"] .contact-form{grid-column:2;grid-row:2/5;grid-template-columns:repeat(2,minmax(0,1fr));align-self:start}
[data-builder-block][data-layout="section-form-brief-first-contact-spread"] label:has(input[name="phone"]),[data-builder-block][data-layout="section-form-brief-first-contact-spread"] label:has(textarea),[data-builder-block][data-layout="section-form-brief-first-contact-spread"] .contact-form>.small-note,[data-builder-block][data-layout="section-form-brief-first-contact-spread"] .contact-form>button{grid-column:1/-1}
[data-builder-block][data-layout="section-form-brief-first-contact-spread"] .contact-shell>div:first-child>.small-note{grid-column:1}
}
@container professional-invitations (max-width:24em){
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"],[data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"],[data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) h2{font-size:max(1rem,8cqi);max-width:none}
[data-builder-block]:is([data-layout="section-testimonials-statement-image-diptychs"],[data-layout="section-testimonials-illustrated-quote-covers"],[data-layout="section-testimonials-working-principle-trail"]) blockquote p{font-size:max(1rem,6cqi)}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] blockquote{margin:1rem .5rem;padding:1rem .5rem}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] .builder-structured-list>.builder-entry:not(:has(>.builder-entry-image)) blockquote{padding:1rem .5rem}
[data-builder-block][data-layout="section-testimonials-illustrated-quote-covers"] figcaption{padding:1rem .5rem}
[data-builder-block][data-layout="section-testimonials-working-principle-trail"] .builder-structured-list>.builder-entry{padding:1rem .5rem}
[data-builder-block]:is([data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"]) .content-copy{font-size:1rem}
[data-builder-block][data-layout="section-cta-consultation-statement"] .content-copy{font-size:max(1rem,7cqi)}
[data-builder-block]:is([data-layout="section-cta-consultation-statement"],[data-layout="section-cta-title-led-invitation"],[data-layout="section-cta-enquiry-tab-header"]) .builder-cta-button{font-size:1rem;padding:1rem .5rem}
[data-builder-block][data-layout="section-cta-enquiry-tab-header"]>.shell{padding:1rem .5rem}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form{padding:1rem .5rem}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form label :is(input,textarea){padding:.75rem .4rem}
[data-builder-block]:is([data-layout="section-form-enquiry-pavilion"],[data-layout="section-form-brief-first-contact-spread"]) .contact-form>button{padding:.85rem .4rem}
[data-builder-block][data-layout="section-form-enquiry-pavilion"] .contact-shell>div:first-child>.content-copy{padding:1rem .5rem}
[data-builder-block][data-layout="section-form-brief-first-contact-spread"] .contact-shell>div:first-child>.content-copy{font-size:max(1rem,6.5cqi)}
}
CSS;
    }
}
