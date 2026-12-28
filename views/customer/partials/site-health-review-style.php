<style>
.site-health :is(.health-tools, .health-copy) {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .5rem;
}
.site-health .health-copy { margin-top: .75rem; gap: .6rem 1rem; }
.site-health .health-copy [role=status] { flex: 1 1 10rem; font-size: .9rem; }
.site-health .health-copy [role=status]:empty { display: none; }
.site-health .health-share-content { min-width: 0; }
.site-health .health-share-content label { font-weight: 690; }
.site-health #site-launch-share-text { line-height: 1.5; font-size: .94rem; }
.site-health .review-button,
.site-health .review-steps button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .55rem;
    border-radius: .65rem;
    border: 1px solid var(--dash-edge);
    padding: .55rem .85rem;
    background: var(--dash-surface);
    color: var(--dash-ink);
    font-size: .925rem;
    font-weight: 650;
    line-height: 1.4;
    min-width: 0;
    min-height: 44px;
}
.site-health .review-button svg,
.site-health .review-steps svg {
    width: 1.25rem;
    height: 1.25rem;
    flex: none;
    fill: none;
    stroke: currentColor;
    stroke-linecap: round;
    stroke-linejoin: round;
    stroke-width: 1.8;
}
.site-health .review-button:hover { border-color: currentColor; }
.site-health .review-button:is(:focus-visible, :hover) { color: var(--dash-action); }
.site-health .review-button:focus-visible,
.site-health .review-steps button:focus-visible {
    outline: 3px solid var(--dash-action);
    outline-offset: 2px;
}
.site-health .health-tools .review-button:first-child,
.site-health .health-copy .review-button { color: var(--dash-action); background: var(--dash-next); border-color: transparent; }
.site-health :is(.health-tools, .health-copy) .review-button:hover { border-color: currentColor; }
.site-health .health-tools .review-button:last-child { border-color: transparent; }
.site-health .health-tools .review-button:last-child:hover { text-decoration: underline; }
@container launch-checks (max-width: 22rem) {
    .site-health .health-tools { gap: .15rem; }
    .site-health .health-tools button { width: 100%; }
}
@container launch-checks (max-width: 14rem) {
    .site-health :is(.health-tools, .health-copy) svg { display: none; }
}

/* Keep the short overview and the long records in a single scroll area on small screens. */
html:has(.health-review:modal) { overflow: hidden; }
.site-health .health-review {
    --review-inset: clamp(1rem, 4vw, 2rem);
    container: launch-review / inline-size;
    width: min(42rem, 100% - 1.5rem);
    max-width: none;
    min-height: min(42rem, 100dvh - 1.5rem);
    max-height: calc(100vh - 1.5rem);
    max-height: calc(100dvh - 1.5rem);
    margin: auto;
    padding: 0;
    border: 1px solid var(--dash-edge);
    border-radius: 1.25rem;
    background: var(--dash-surface);
    color: var(--dash-ink);
    box-shadow: 0 1.5rem 6rem #16101942;
    overscroll-behavior: contain;
    scroll-padding-block: 1rem;
}
.site-health .health-review[open] { display: flex; flex-direction: column; }
.health-review > * { flex: none; }
.health-review::backdrop { background: rgb(18 13 22 / .63); }
.health-review .review-top,
.health-review .review-controls {
    display: flex;
    gap: .75rem;
    align-items: center;
    justify-content: space-between;
    padding: .85rem var(--review-inset);
}
.health-review .review-top > div { min-width: 0; }
.health-review .review-top strong { display: inline-flex; align-items: center; gap: .55rem; font-size: 1rem; }
.health-review .review-top strong::before {
    content: "";
    width: .8rem;
    height: .85rem;
    border-inline: .3rem solid var(--dash-action);
    transform: skew(-18deg);
}
.health-review #launch-review-site {
    display: block;
    color: var(--dash-muted);
    font-size: .87rem;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}
.health-review .review-top button { flex: none; border-radius: 50%; width: 44px; padding: 0; }
.health-review .review-steps {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    padding: .25rem var(--review-inset) .75rem;
    gap: .35rem;
}
.site-health .review-steps button {
    flex-direction: column;
    gap: .3rem;
    padding: .6rem .2rem;
    font-size: .84rem;
    color: var(--dash-muted);
    border-color: transparent;
}
.site-health .review-steps button:hover { color: var(--dash-action); border-color: var(--dash-edge); }
.site-health .review-steps button[aria-current] {
    background: var(--dash-next);
    color: var(--dash-action);
    box-shadow: inset 0 -3px currentColor;
}
.health-review .review-lead {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 28%;
    column-gap: 1rem;
    padding: 1.25rem var(--review-inset);
    background: linear-gradient(125deg, transparent 74%, color-mix(in srgb, var(--dash-action) 7%, transparent) 74%) var(--dash-canvas);
}
.health-review .review-lead img { grid-area: 1 / 2 / 4 / 3; align-self: center; width: 100%; height: auto; }
.health-review .review-lead h2 {
    font-size: clamp(1.35rem, 4.7cqi, 1.9rem);
    line-height: 1.15;
    font-weight: 740;
    letter-spacing: -.03em;
    text-wrap: balance;
    margin: .3rem 0 .55rem;
}
.health-review .review-lead h2:focus-visible { outline: none; }
.health-review .review-lead:has(h2:focus-visible) { box-shadow: inset .25rem 0 var(--dash-action); }
.health-review .review-lead p { margin: 0; font-size: .9rem; color: var(--dash-muted); text-wrap: pretty; }
.health-review #launch-review-note { color: var(--dash-action); font-size: .75rem; font-weight: 750; letter-spacing: .06em; text-transform: uppercase; }
.health-review .review-hold { margin: 0; padding: .75rem var(--review-inset); background: var(--dash-warning-paper); color: var(--dash-warning-ink); font-weight: 630; }
.health-review .review-record,
.health-review .review-summary { padding: 1.25rem var(--review-inset); container: launch-checks / inline-size; }
.site-health .health-review .health-records { display: block; }
.site-health .health-review .health-return { display: none; }
.site-health .health-review .health-record { padding: 0; border-top: none; }
.site-health .health-review .health-check-target { font-size: 1.08rem; gap: .5rem .75rem; text-wrap: balance; }
.site-health .health-review .health-record > .health-next { margin-block-start: .25rem; }
@container launch-review (min-width: 16rem) {
    .site-health .health-review .health-dns-guide img { display: none; }
}
.site-health .health-review .health-dns-guide summary { font-size: .92rem; }
.site-health .health-review .health-drafts { padding-inline: 0; margin-top: .75rem; }
.site-health .health-review .site-health-priority { grid-template-columns: minmax(0, 1fr); }
.health-review .review-controls {
    margin-top: auto;
    border-top: 1px solid var(--dash-edge);
    background: var(--dash-surface);
}
.site-health .review-controls button:last-child {
    background: var(--dash-action);
    color: var(--dash-on-action);
    border-color: var(--dash-action);
}
.site-health .review-controls button:last-child:hover { background: var(--dash-action-hover); }
@media (min-height: 40rem) {
    .site-health .health-review { scroll-padding-bottom: 6rem; }
    .health-review .review-controls { position: sticky; bottom: 0; }
}
@container launch-review (max-width: 30rem) {
    .health-review .review-steps { padding-inline: .75rem; gap: .2rem; }
    .site-health .review-steps button { padding: .45rem .1rem; font-size: .8rem; }
    .health-review .review-lead { grid-template-columns: minmax(0, 1fr) 25%; column-gap: .5rem; padding-block: 1rem; }
    .health-review .review-lead img { grid-row: 2; }
    .health-review .review-lead p { grid-column: 1 / -1; }
    .health-review .review-controls { gap: .5rem; }
    .site-health .review-controls button { padding-inline: .7rem; }
}
@container launch-review (max-width: 22rem) {
    .health-review .review-steps button span {
        position: absolute;
        width: 1px;
        height: 1px;
        clip-path: inset(50%);
        overflow: hidden;
    }
    .site-health .review-controls button svg { display: none; }
}
@container launch-review (max-width: 16rem) {
    .health-review .review-lead { grid-template-columns: minmax(0, 1fr); }
    .health-review .review-lead img { display: none; }
    .health-review .review-controls { display: grid; grid-template-columns: minmax(0, 1fr); position: static; }
    .site-health .review-steps button svg { width: 1rem; }
    .site-health .health-review .health-dns-guide { padding-inline: .4rem !important; }
    .site-health .review-summary :is(.site-health-priority, .site-health-coverage-notice) { padding: .5rem; }
    .site-health .review-summary .site-health-priority svg { display: none; }
}
@container launch-review (max-width: 8.5rem) {
    .health-review :is(.review-top, .review-lead, .review-record, .review-summary, .review-controls) {
        padding-inline: .5rem;
    }
    .health-review #launch-review-site { white-space: normal; overflow-wrap: anywhere; }
}
@media (forced-colors: active) {
    .site-health .review-button,
    .site-health .review-steps button,
    .site-health :is(.health-tools, .health-copy) .review-button { border: 1px solid ButtonText; }
    .site-health .review-steps button[aria-current] { border: 3px solid Highlight; }
    .site-health .health-review .review-lead h2:focus-visible { outline: 2px solid Highlight; outline-offset: 2px; }
    .site-health .health-review :focus-visible { outline-color: Highlight; }
}
</style>
