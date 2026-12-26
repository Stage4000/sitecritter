<style>
/* Keep the account journey inside one surface, using the public theme tokens. */
#sitecritter-app-main:has(> .site-auth-entry) {
    display: grid;
    grid-template-columns: minmax(0,1fr);
    align-content: center;
    padding-inline: clamp(12px,3vw,40px);
    background: radial-gradient(ellipse at 13% 8%,var(--auth-wash),transparent 58%),var(--auth-page);
}
#sitecritter-app-main:has(> .site-auth-entry) > .container:has(.site-notice) {
    max-width: 68rem;
    padding-inline: 0;
}
.site-auth.site-auth-entry {
    padding: 0;
    width: min(100%,33rem);
    margin: clamp(14px,3vw,40px) auto;
    gap: 0;
    min-width: 0;
    grid-template-columns: minmax(0,1fr);
    background: var(--auth-surface);
    border: 1px solid var(--auth-edge);
    border-radius: 1.45rem;
    box-shadow: 0 20px 60px -20px var(--auth-shadow);
}
.site-auth-entry .site-auth-card {
    grid-area: 1/1;
    width: 100%;
    align-self: center;
    padding: clamp(17px,3.5vw,42px);
    background: transparent;
    box-shadow: none;
    border: 0;
    container: entry / inline-size;
}
@media (min-width: 64rem) {
    .site-auth.site-auth-entry {
        grid-template-columns: repeat(2,minmax(0,1fr));
        width: min(100%,68rem);
    }
    .site-auth-entry .site-auth-card { grid-column: 2; }
    .site-auth-entry .site-auth-story {
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-self: stretch;
        justify-self: stretch;
        gap: 1rem;
        margin: 0;
        padding: clamp(24px,3.3vw,48px) 0 1.5rem;
        position: relative;
        isolation: isolate;
        border: 0;
        border-right: 1px solid var(--auth-edge);
        border-radius: 1.4rem 0 0 1.4rem;
        background: linear-gradient(150deg,var(--auth-page),var(--auth-wash) 65%);
        overflow: hidden;
        overflow-wrap: anywhere;
    }
    .site-auth-entry .site-auth-story::before {
        content: '';
        position: absolute;
        z-index: -1;
        inset: 0;
        background: radial-gradient(var(--auth-accent) 1.1px,transparent 1.3px) 0 0/15px 15px;
        opacity: .22;
        mask-image: linear-gradient(235deg,#000,transparent 27%,transparent 67%,#000);
    }
    .site-auth-entry .site-auth-story-copy { padding: 0 clamp(28px,3.5vw,48px); }
    .site-auth-entry .site-auth-eyebrow {
        display: flex;
        align-items: center;
        gap: .7rem;
        margin-bottom: .75rem;
        font-size: .78rem;
        text-transform: uppercase;
        letter-spacing: .085em;
    }
    .site-auth-entry .site-auth-eyebrow::before {
        content: '';
        flex: none;
        width: 1.9rem;
        height: .2rem;
        border-radius: .2rem;
        background: currentColor;
    }
    .site-auth-entry .site-auth-story-copy h2 {
        font-size: clamp(2rem,3.4vw,3rem);
        font-weight: 780;
        line-height: 1.06;
        letter-spacing: -.052em;
        max-width: 17ch;
        text-wrap: balance;
    }
    .site-auth-entry .site-auth-story-copy > p:last-child { font-size: 1.03rem; line-height: 1.55; max-width: 36ch; }
    .site-auth-entry .site-auth-story-art {
        position: relative;
        overflow: visible;
        background: none;
        width: 94%;
        align-self: center;
    }
    .site-auth-entry .site-auth-story-art::before {
        content: '';
        position: absolute;
        z-index: -1;
        left: 12%;
        top: 2%;
        width: 76%;
        aspect-ratio: 1;
        border-radius: 50%;
        border: 1px solid color-mix(in srgb,var(--auth-accent) 14%,transparent);
        box-shadow: 0 0 0 28px color-mix(in srgb,var(--auth-accent) 4%,transparent);
        background: color-mix(in srgb,var(--auth-surface) 48%,transparent);
    }
}
.site-auth-entry h1 {
    line-height: 1.12;
    margin: 0 0 .55rem;
    letter-spacing: -.042em;
    text-wrap: balance;
    font-weight: 780;
    font-size: clamp(1.7rem,2.55vw,2.1rem);
}
.site-auth-entry .site-auth-intro {
    line-height: 1.5;
    font-size: .97rem;
    margin: 0 0 1.25rem;
}
.site-auth-entry .site-auth-steps { margin: 1.1rem 0; }
.site-auth-entry .site-auth-steps li { gap: .45rem; padding-block-end: .55rem; }
.site-auth-entry .site-auth-plan {
    margin-block-end: 1rem;
    padding: .75rem .85rem;
    border-radius: .85rem;
}
.site-auth-entry .site-auth-plan > :is(h2,p) { line-height: 1.42; }
.site-auth-entry .site-auth-plan > h2 { margin: 0; }
.site-auth-entry .entry-field { min-width: 0; margin-block-end: 1.05rem; }
.site-auth-entry .entry-field .form-label { font-size: .93rem; margin: 0 0 .35rem; }
.site-auth-entry .form-control {
    min-height: max(46px,2.8rem);
    padding: .52rem .75rem;
    min-width: 0;
}
.site-auth-entry .form-control:focus { position: relative; z-index: 1; border-color: var(--auth-accent); }
.site-auth-entry .form-control:focus-visible { outline-width: 2px; outline-offset: 2px; }
.site-auth-entry .form-control[aria-invalid=true] { border-color: var(--auth-accent); box-shadow: inset 0 0 0 1px var(--auth-accent); }
.site-auth-entry .form-text { font-size: .86rem; }
.site-auth-entry .form-text:empty { margin: 0; }
.site-auth-entry [data-error],
.site-auth-entry .entry-field:has([data-entry-invalid]) .form-text { color: var(--auth-accent); }
.site-auth-entry #register-password-hint[data-met]::before {
    content: '';
    display: inline-block;
    width: .45rem;
    height: .75rem;
    transform: rotate(45deg);
    border: solid currentColor;
    border-width: 0 2px 2px 0;
    margin: 0 .55rem .1rem .2rem;
}
.site-auth-entry .site-auth-password-field { gap: 0; flex-wrap: nowrap; }
.site-auth-entry .site-auth-password-field .form-control { flex: 1 1 0; }
.site-auth-entry .site-auth-password-field:has(button:not([hidden])) .form-control { border-radius: .65rem 0 0 .65rem; }
.site-auth-entry .site-auth-password-toggle {
    border-radius: 0 .65rem .65rem 0;
    border-left: 0;
    min-width: max(60px,4.5rem);
    padding: .45rem .6rem;
    font-size: .86rem;
    font-weight: 650;
    background: var(--auth-page);
    color: var(--auth-ink);
}
.site-auth-entry .site-auth-password-toggle:is(:hover,:focus-visible) { background: var(--auth-wash); color: var(--auth-accent); }
.site-auth-entry .entry-login-password {
    display: grid;
    grid-template-columns: max-content minmax(0,1fr);
    margin-top: -.45rem;
}
.site-auth-entry .entry-login-password .form-label { align-self: center; margin: 0; }
.site-auth-entry .entry-login-password :is(.site-auth-password-field,.form-text) { grid-column: 1/-1; }
.site-auth-entry .entry-forgot {
    grid-area: 1/2;
    display: inline-flex;
    justify-self: end;
    align-items: center;
    min-height: 44px;
    font-size: .85rem;
    text-align: right;
    color: var(--auth-accent);
    font-weight: 650;
    text-underline-offset: .2em;
}
.site-auth-entry .site-auth-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .75rem;
    min-height: max(48px,2.9rem);
    padding: .6rem .9rem;
    border-radius: .7rem;
    overflow-wrap: anywhere;
}
.site-auth-entry .site-auth-submit::after {
    content: '';
    width: .5rem;
    height: .5rem;
    border: solid currentColor;
    border-width: 2px 2px 0 0;
    transform: rotate(45deg);
    flex: none;
}
.site-auth-entry .site-auth-alternate {
    display: flex;
    justify-content: center;
    align-items: center;
    flex-wrap: wrap;
    gap: 0 .4rem;
    margin-top: 1rem;
    padding-top: .55rem;
    font-size: .9rem;
    text-align: center;
}
.site-auth-entry .site-auth-alternate a { max-width: 100%; }
.site-auth-entry .entry-delivery { margin: .9rem 0 0; color: var(--auth-muted); font-size: .9rem; }
.site-auth-entry .entry-notices:not(:empty),.site-auth-entry .entry-summary { margin: 1rem 0; }
.site-auth-entry .entry-notices .site-notice { margin-bottom: 0; padding: .8rem .95rem; font-size: .92rem; }
.site-auth-entry .entry-notices .site-notice + .site-notice { margin-top: .55rem; }
.site-auth-entry .entry-notices .site-auth-alternate { border: 0; margin: 0; padding: 0; justify-content: start; }
.site-auth-entry .entry-notices > .site-notice:focus { outline: 2px solid currentColor; outline-offset: -2px; }
.site-auth-entry .entry-summary:focus { outline: 2px solid var(--auth-accent); outline-offset: 2px; }
.site-auth-entry .entry-notices:has(.site-auth-alternate) { margin-bottom: .5rem; }
.site-auth-entry .entry-notices:has(.site-auth-alternate) + .site-auth-steps { margin-top: 0; }
.site-auth-entry .entry-summary {
    background: var(--auth-wash);
    padding: .75rem .95rem .3rem;
    border-radius: .85rem;
    font-size: .91rem;
    color: var(--auth-ink);
}
.site-auth-entry .entry-summary strong { display: block; }
.site-auth-entry .entry-summary button {
    border: 0;
    padding: 0;
    margin-right: .9rem;
    max-width: 100%;
    background: transparent;
    color: var(--auth-accent);
    font-size: .88rem;
    font-weight: 650;
    text-decoration: underline;
    text-underline-offset: .2em;
    min-height: 44px;
}
.site-auth-entry :is(input,button,.entry-notices > .site-notice,.entry-summary) { scroll-margin-block: 5rem 2rem; }
@container entry (max-width: 24rem) {
    .site-auth-entry .site-auth-steps { margin-block: .9rem; }
    .site-auth-entry .site-auth-steps li { font-size: .83rem; }
    .site-auth-entry .site-auth-plan { padding: .65rem .75rem; gap: .2rem .65rem; margin-bottom: .875rem; }
    .site-auth-entry .entry-field { margin-bottom: .75rem; }
    .site-auth-entry .site-auth-alternate { margin-top: .8rem; padding-top: .35rem; }
    .site-auth-entry .site-auth-intro { margin-bottom: 1rem; }
}
@container entry (max-width: 18rem) {
    .site-auth-entry h1 { font-size: 1.48rem; }
    .site-auth.site-auth-entry .site-auth-plan { padding: .5rem .625rem; margin-bottom: .65rem; }
    .site-auth-entry .site-auth-plan .plan-includes { font-size: .825rem; }
    .site-auth-entry .site-auth-plan details { margin-block-start: .35rem; }
}
@container entry (min-width: 15rem) and (max-width: 18rem) {
    .site-auth-entry .site-auth-steps { grid-template-columns: minmax(0,1.1fr) minmax(0,1fr); gap: .35rem; margin-block: .75rem; }
    .site-auth-entry .site-auth-steps li { gap: .25rem; font-size: .8rem; }
    .site-auth-entry .site-auth-steps li::before { inline-size: 1.25rem; block-size: 1.25rem; }
    .site-auth-entry .entry-field { margin-bottom: .65rem; }
    .site-auth-entry .entry-field .form-label { margin-bottom: .25rem; }
}
@container entry (max-width: 16rem) {
    .site-auth-entry .entry-login-password { display: block; margin-top: 0; }
    .site-auth-entry .entry-login-password .form-label { margin-bottom: .35rem; }
    .site-auth-entry .entry-forgot { text-align: left; }
}
@container entry (max-width: 12rem) {
    .site-auth-entry h1 { font-size: 1.32rem; }
    .site-auth-entry .site-auth-password-field { flex-direction: column; gap: .35rem; }
    .site-auth-entry .site-auth-password-field .form-control { flex: auto; }
    .site-auth-entry .site-auth-password-field:has(button:not([hidden])) .form-control,
    .site-auth-entry .site-auth-password-toggle { border-radius: .65rem; border: 1px solid var(--auth-control-edge); }
}
@container entry (max-width: 9rem) {
    .site-auth-entry .site-auth-form:has(#reset-new-password) .site-auth-submit {
        padding-inline: min(.9rem, 4cqi);
        gap: min(.75rem, 3cqi);
    }
}
@media (forced-colors: active) {
    .site-auth-entry .entry-summary { border: 1px solid; }
    .site-auth-entry .form-control[aria-invalid=true] { border: 2px dashed; }
}
</style>
