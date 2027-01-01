<style>
.register-guide {
    --guide-line: color-mix(in srgb, var(--auth-accent) 24%, var(--auth-surface));
    --guide-blush: color-mix(in srgb, var(--auth-wash) 60%, var(--auth-surface));
    margin-block-end: 1.1rem;
    color: var(--auth-ink);
    font-size: .9rem;
}
.register-guide [hidden] { display: none; }
.guide-trigger::-webkit-details-marker { display: none; }
.guide-symbols { position: absolute; }
.guide-paper { fill: var(--auth-surface); }
.guide-color { fill: var(--auth-accent); }
.guide-tint { fill: var(--auth-wash); }
.guide-inverse { stroke: var(--auth-on-accent); }
.guide-trigger {
    width: 100%;
    display: grid;
    grid-template-columns: 3.35rem minmax(0,1fr) auto auto;
    align-items: center;
    gap: .8rem;
    padding: .7rem 1rem;
    border: 1px solid var(--guide-line);
    border-radius: .85rem;
    background: linear-gradient(105deg,var(--auth-wash),var(--guide-blush) 70%);
    color: var(--auth-ink);
    cursor: pointer;
    text-align: left;
    overflow-wrap: anywhere;
    list-style: none;
}
.guide-trigger::after {
    content: '';
    width: .55rem;
    height: .55rem;
    rotate: 45deg;
    border: solid var(--auth-accent);
    border-width: 2px 2px 0 0;
}
.guide-trigger:focus-visible { outline: 3px solid var(--auth-accent); outline-offset: 3px; }
.guide-trigger:hover { border-color: var(--auth-accent); }
.guide-trigger svg, .guide-offer svg { width: 100%; color: var(--auth-accent); }
.guide-label { display: grid; gap: .125rem; }
.guide-label strong { font-size: .975rem; letter-spacing: -.015em; }
.guide-price { color: var(--auth-muted); font-size: .84rem; }
.guide-change { color: var(--auth-accent); font-size: .84rem; font-weight: 650; }
.register-guide details[open] .guide-trigger::after { rotate: 135deg; }
@container entry (max-width: 24rem) {
    .register-guide { margin-block-end: .8rem; }
    .guide-trigger { grid-template-columns: 2.8rem minmax(0,1fr) auto; gap: .55rem; padding: .6rem .85rem .6rem .55rem; }
    .guide-trigger:not(.guide-selected) .guide-change { display: none; }
    .guide-selected .guide-change { grid-column: 2; }
    .guide-selected::after { grid-area: 1 / 3 / span 2; }
    .guide-selected svg { grid-row: span 2; }
    .guide-label strong { font-size: .895rem; }
    .guide-price { font-size: .8rem; }
}
@container entry (max-width: 18rem) {
    .guide-trigger { grid-template-columns: 2.25rem minmax(0,1fr) auto; gap: .2rem .4rem; padding: .55rem .7rem .55rem .45rem; }
    .guide-label strong { font-size: .85rem; }
}
@container entry (max-width: 15rem) {
    .guide-trigger { grid-template-columns: minmax(0,1fr) auto; }
    .guide-trigger svg { display: none; }
    .guide-selected .guide-change { grid-column: 1; }
    .guide-selected::after { grid-column: 2; }
}
html:has(.register-guide dialog[open]) { overflow: hidden; }
.register-guide dialog {
    width: min(44rem,100% - 1.25rem);
    max-width: none;
    max-height: calc(100dvh - 1.25rem);
    padding: clamp(14px,4vw,30px);
    border: 1px solid var(--auth-edge);
    border-radius: 1.35rem;
    color: var(--auth-ink);
    background: var(--auth-surface);
    box-shadow: 0 20px 64px -16px #150d1466;
    overflow-wrap: anywhere;
    overscroll-behavior: contain;
}
.register-guide dialog::backdrop { background: rgb(22 14 22 / .52); backdrop-filter: blur(4px); }
.register-guide dialog :is(button,input,select) { scroll-margin-block: .6rem; }
.register-guide details .guide-content { margin-block: .75rem 1rem; }
.register-guide details :is(.guide-heading,.guide-feedback) { display: none; }
.guide-content { container: plans / inline-size; }
.guide-heading { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
.guide-heading h2 { margin: 0; font-size: clamp(1.3rem,4vw,1.75rem); font-weight: 760; letter-spacing: -.04em; }
.guide-content p { margin: .35rem 0 0; color: var(--auth-muted); line-height: 1.45; }
.guide-close, .guide-skip, .guide-feedback button {
    border: 0;
    background: transparent;
    color: var(--auth-accent);
    min-height: 44px;
    font-weight: 650;
    padding: 0;
}
.guide-close { flex: none; width: 44px; border-radius: 50%; color: var(--auth-ink); background: var(--auth-page); }
.guide-close:hover { background: var(--auth-wash); }
.guide-filters { display: flex; flex-wrap: wrap; gap: .7rem 1.25rem; margin-block: 1.35rem .55rem; }
.guide-filters fieldset { flex: 2 1 21rem; min-width: 0; }
.guide-filters legend, .guide-filters > label { float: none; font-weight: 650; font-size: .85rem; margin: 0; }
.guide-filters fieldset div {
    display: flex;
    flex-wrap: wrap;
    border: 1px solid var(--auth-control-edge);
    border-radius: .7rem;
    margin-top: .35rem;
}
.guide-filters fieldset label {
    position: relative;
    min-height: 44px;
    display: grid;
    place-items: center;
    flex: 1 1 0;
    min-width: 0;
    text-align: center;
    overflow-wrap: anywhere;
    padding: .5em;
    border-radius: .6rem;
    font-weight: 600;
    font-size: .86rem;
    cursor: pointer;
}
.guide-filters fieldset label:hover { background: var(--guide-blush); }
.guide-filters label:has(input:checked) { background: var(--auth-accent); color: var(--auth-on-accent); }
.guide-filters label:has(input:focus-visible) { outline: 3px solid var(--auth-accent); outline-offset: 3px; z-index: 1; }
.guide-filters input { position: absolute; width: 1px; height: 1px; opacity: 0; }
.guide-filters > label { flex: 1 1 11rem; min-width: 0; }
.guide-filters select {
    display: block;
    width: 100%;
    margin-top: .35rem;
    padding-inline: .5rem;
    min-height: 46px;
    border-radius: .7rem;
    border: 1px solid var(--auth-control-edge);
    background: var(--auth-surface);
    color: var(--auth-ink);
}
.guide-filters select:focus-visible { outline: 3px solid var(--auth-accent); outline-offset: 3px; }
.guide-feedback { display: flex; align-items: center; flex-wrap: wrap; gap: .25rem 1rem; min-height: 44px; }
.guide-feedback:has(.guide-relax:not([hidden])) { padding: 1rem; background: var(--guide-blush); border-radius: .85rem; }
.guide-feedback .guide-results { margin: 0 auto 0 0; font-size: .88rem; font-weight: 600; }
.guide-feedback .guide-relax { background: var(--auth-accent); color: var(--auth-on-accent); border-radius: .7rem; padding: .5rem .8rem; }
.guide-feedback .guide-relax:hover { background: var(--auth-accent-hover); }
.guide-options { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit,minmax(min(100%,17rem),1fr)); margin-top: .55rem; }
.guide-offer {
    display: grid;
    grid-template-columns: minmax(0,1fr) 5rem;
    grid-template-rows: auto auto auto 1fr auto;
    align-items: start;
    gap: .35rem .6rem;
    border: 1px solid var(--auth-edge);
    border-radius: 1rem;
    padding: 1.2rem;
    background: linear-gradient(160deg,var(--auth-page),var(--auth-surface) 60%);
    color: var(--auth-ink);
    text-decoration: none;
    text-align: left;
    overflow-wrap: anywhere;
}
.guide-offer:is(:hover,[aria-current]) { border-color: var(--auth-accent); box-shadow: inset 0 0 0 1px var(--auth-accent); color: var(--auth-ink); }
.guide-offer svg { grid-area: 1 / 2 / span 2 / 3; }
.guide-product { font-size: .8rem; font-weight: 600; color: var(--auth-muted); }
.guide-name { font-size: 1.3rem; letter-spacing: -.025em; line-height: 1.2; }
.guide-rate, .guide-features, .guide-action { grid-column: 1/-1; }
.guide-rate { margin-top: .25rem; font-size: .85rem; color: var(--auth-muted); }
.guide-rate strong { color: var(--auth-ink); font-size: 1.65rem; letter-spacing: -.035em; }
.guide-features { display: grid; gap: .3rem; margin-block: .35rem .75rem; font-size: .875rem; }
.guide-features > span { position: relative; padding-inline-start: 1.25rem; }
.guide-features > span::before { content: ''; position: absolute; inset-inline-start: 0; width: .42rem; height: .72rem; margin: .15rem 0 0 .2rem; rotate: 45deg; border: solid var(--auth-accent); border-width: 0 2px 2px 0; }
.guide-action {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    column-gap: .3em;
    text-align: center;
    min-height: 44px;
    padding: .4rem;
    color: var(--auth-accent);
    border: 1px solid var(--auth-accent);
    border-radius: .65rem;
    font-weight: 650;
}
.guide-offer:is(:hover,:focus-visible,[aria-current]) .guide-action { background: var(--auth-accent); color: var(--auth-on-accent); }
.guide-content .guide-note { font-size: .85rem; margin-top: 1.05rem; }
.guide-skip { display: block; margin: .5rem auto -.45rem; }
.guide-skip:hover, .guide-reset:hover { text-decoration: underline; text-underline-offset: .2em; }
@container plans (max-width: 35rem) {
    .guide-options { gap: .6rem; }
    .guide-offer { padding: .8rem; gap: .1rem .55rem; grid-template-columns: minmax(0,1fr) 4rem; }
    .guide-name { font-size: 1.12rem; }
    .guide-rate { margin: 0; }
    .guide-rate strong { font-size: 1.25rem; }
    .guide-features { display: flex; flex-wrap: wrap; gap: .2rem .8rem; margin: .3rem 0 .5rem; font-size: .8rem; }
    .guide-features .guide-wide { display: none; }
    .guide-features > span { padding-inline-start: 0; }
    .guide-features > span::before { display: none; }
    .guide-features > span + span::before { display: block; width: 0; height: .95em; top: .25em; left: -.4rem; margin: 0; border-width: 0 0 0 1px; border-color: var(--auth-control-edge); rotate: none; }
    .guide-filters { margin-block: .85rem .25rem; }
    .guide-filters > label { display: flex; align-items: center; gap: .45rem; }
    .guide-filters select { flex: 1; min-width: 0; margin: 0; }
}
@container plans (max-width: 20rem) {
    .guide-filters fieldset label { font-size: .8rem; padding-inline: .35rem; }
    .guide-filters > label { font-size: .8rem; }
    .guide-filters select { padding-inline: .25rem; }
}
@container plans (max-width: 15rem) {
    .guide-heading h2 { font-size: 1.1rem; }
    .guide-features > span + span::before { display: none; }
    .guide-filters > label { display: block; }
    .guide-filters select { width: 100%; margin-top: .35rem; }
    .guide-filters fieldset label { flex-basis: 100%; }
    .guide-offer { grid-template-columns: minmax(0,1fr); padding: .5rem; }
    .guide-offer svg { display: none; }
}
@media (forced-colors: active) {
    .guide-offer, .guide-trigger, .guide-close { border-color: ButtonText; }
    .guide-filters label:has(input:checked), .guide-offer[aria-current] { outline: 2px solid Highlight; outline-offset: -3px; }
}
</style>
