<style>
.site-launch-header, .site-launch-links {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .25rem 1.25rem;
}
.site-launch-header { justify-content: space-between; margin-block-end: 1rem; }
.site-launch-header > *, .site-launch-links > * { min-width: 0; }
.site-launch-header h1 { margin: 0; }
.site-launch-header .site-dashboard-kicker::before {
    content: "";
    display: inline-block;
    width: .36rem;
    height: .78em;
    transform: skew(-18deg);
    margin-inline: .1rem .5rem;
    background: currentColor;
}
.site-launch-header a, .site-launch-links a {
    display: inline-flex;
    align-items: center;
    gap: .45rem;
    min-height: 44px;
    max-width: 100%;
    font-size: .875rem;
    font-weight: 650;
    text-underline-offset: .22em;
}
.site-service-overview .site-launch-header a:not(.btn) { color: var(--dash-muted); text-decoration: none; }
.site-service-overview .site-launch-header a:is(:hover, :focus-visible) { color: var(--dash-action); text-decoration: underline; }
.site-launch-domain svg { flex: none; width: 1.1rem; height: 1.1rem; stroke: currentColor; fill: none; stroke-width: 1.6; }
.site-launch-domain span { min-width: 0; }
.site-launch { container: launch / inline-size; }
.site-launch .site-launch-panel {
    background-image: linear-gradient(225deg, var(--dash-action) 17%, transparent 18% 24%, var(--dash-next) 25% 42%, transparent 43%);
    background-position: right top;
    background-size: 2.6rem 2.6rem;
    background-repeat: no-repeat;
    scroll-margin-block-start: min(13rem, 24vh);
}
:is(.site-launch .site-launch-panel, .site-launch-hold):target:focus-visible { outline: 3px solid var(--dash-action); outline-offset: 3px; }
.site-launch-panel h2 { font-size: clamp(1.25rem, 3cqi, 1.5rem); font-weight: 720; margin: 0 0 .45rem; text-wrap: balance; }
.site-launch-panel p { max-width: 68ch; color: var(--dash-muted); margin: 0 0 .9rem; text-wrap: pretty; }
.site-launch-panel .site-service-advanced {
    margin-top: .9rem;
    border-block-start: 1px solid var(--dash-edge);
    font-size: .9rem;
}
.site-launch-panel .site-service-advanced + .site-service-advanced { margin-top: 0; }
.site-launch-panel .site-service-advanced summary { font-weight: 600; }
.site-launch-panel .site-service-advanced summary::marker { color: var(--dash-action); }
.site-launch-panel .site-service-advanced summary span { color: var(--dash-muted); }
.site-launch-links .site-compare-drafts { flex-wrap: wrap; padding-block: .35rem; }
.site-launch-links .site-compare-drafts span {
    background: var(--dash-warning-paper, #fff3d5);
    color: var(--dash-warning-ink, #6c4208);
    padding: .16rem .5rem;
    font-size: .825rem;
    border-radius: .4rem;
}
.site-launch-panel .first-homepage { margin: 0; padding: 0; border: 0; background: transparent; }
.site-launch-setup { display: grid; align-items: center; gap: 1rem; grid-template-columns: minmax(0, 1fr); }
.site-launch-progress {
    list-style: none;
    padding: .9rem 0 0;
    border-top: 1px solid var(--dash-edge);
    margin: 0;
    color: var(--dash-muted);
    font-size: .875rem;
    line-height: 1.5;
}
.site-launch-progress li { position: relative; padding-inline-start: 1.7rem; }
.site-launch-progress li + li { margin-top: .7rem; }
.site-launch-progress strong { color: var(--dash-ink); font-weight: 650; }
.site-launch-progress li::before {
    content: "";
    position: absolute;
    inset: .14rem auto auto 0;
    width: 1rem;
    height: 1rem;
    border-radius: 50%;
    border: 1px solid currentColor;
}
.site-launch-progress li[aria-current]::before { background: var(--dash-action); border-color: var(--dash-action); box-shadow: inset 0 0 0 3px var(--dash-surface); }
.site-launch-progress li[aria-current] strong { color: var(--dash-action); }
.site-launch-progress .recorded::before { background: var(--dash-success-paper); border-color: var(--dash-success-paper); }
.site-launch-progress .recorded::after {
    content: "";
    position: absolute;
    inset: .43rem auto auto .27rem;
    width: .5rem;
    height: .3rem;
    border: solid var(--dash-success-ink);
    border-width: 0 0 2px 2px;
    transform: rotate(-45deg);
}
@container launch (max-width: 36rem) {
    .site-launch-panel .first-homepage { grid-template-columns: minmax(0, 1fr); }
    .site-launch-panel .first-homepage-art { display: none; }
}
@container launch (max-width: 24rem) {
    .site-launch-panel .site-launch-links .btn { width: 100%; }
    .site-launch-panel .site-launch-links { justify-content: center; }
}
@container launch (max-width: 16rem) {
    .site-service-overview .site-launch-panel .card-body { padding: .7rem .45rem; }
    .site-service-overview .site-launch-panel .btn { padding-inline: .3rem; }
    .site-launch-progress li { padding-inline-start: 1.3rem; }
}
@container launch (min-width: 45rem) {
    .site-launch-setup:has(.site-launch-progress) { grid-template-columns: minmax(0, 1fr) minmax(18rem, 40%); gap: 1.5rem; }
    .site-launch-progress { border-top: 0; border-inline-start: 1px solid var(--dash-edge); padding: .35rem 0 .35rem 1.5rem; }
}
.site-service-overview .site-launch + .site-service-summary {
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 8rem), 1fr));
    gap: .9rem;
    margin-block: 1.1rem;
}
.site-service-overview .site-launch + .site-service-summary > div { border: none; background: none; padding: 0 .25rem; }
.site-service-overview .site-launch + .site-service-summary dd { margin-top: .2rem; }
.site-service-overview .site-launch + .site-service-summary .status-on_hold {
    background: var(--dash-danger-paper);
    color: var(--dash-danger);
}
.site-launch-hold { padding-inline-start: 1rem; border-inline-start: .2rem solid var(--dash-danger); }
.site-launch-hold strong { display: block; }
.site-launch-checklist > summary span { display: inline-block; margin-inline-start: .75rem; }
.site-launch-domain-form .site-launch-domain-entry { display: flex; gap: .65rem; flex-wrap: wrap; }
.site-launch-domain-entry input { flex: 1 1 15rem; min-width: 0; }
.site-launch-domain-form .form-label { font-weight: 600; }
.site-launch-domain-form .form-text { margin-block: .55rem 1rem; }
@media (max-width: 47.999rem) {
    .site-launch-header { margin-block-end: 0; }
    .site-launch-header .site-launch-links { column-gap: .65rem; }
    .site-launch-header .site-launch-links a { font-size: .82rem; }
    .site-launch-domain-entry .btn { width: 100%; }
    .site-launch-checklist > summary span { display: block; margin-inline-start: 0; }
}
@media (forced-colors: active) {
    .site-launch-progress li[aria-current]::before { border: 4px double Highlight; }
    .site-launch-progress .recorded::after { border-color: CanvasText; }
}
</style>
