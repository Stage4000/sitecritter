<style>
/* Size the customer workspace to the area beside the sidebar. */
.dashboard-home {
    container: dashboard-home / inline-size;
    overflow-wrap: anywhere;
}
.dashboard-home .site-dashboard-intro {
    align-items: center;
    gap: .25rem 1rem;
    margin-block-end: .55rem;
}
.dashboard-home .site-dashboard-intro h1 { margin: 0; }
.dashboard-home .site-dashboard-intro > .site-link,
.dashboard-home :is(.dashboard-address, .dashboard-back, .dashboard-first-billing .site-link) {
    display: inline-flex;
    align-items: center;
    min-block-size: 44px;
    max-inline-size: 100%;
    font-size: .875rem;
    font-weight: 600;
    color: var(--dash-action);
    text-underline-offset: .2em;
}
.dashboard-home .site-dashboard-intro > div { flex: 0 1 auto; }
.dashboard-home .site-dashboard-tabs { gap: .1rem clamp(.8rem, 2cqi, 1.5rem); margin-block-end: .95rem; }
.dashboard-home .site-dashboard-tabs a { display: inline-flex; align-items: center; }
.dashboard-home .dashboard-priorities {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: .75rem;
    margin-block-end: 1rem;
}
.dashboard-home .dashboard-priorities > * { min-inline-size: 0; margin-block: 0; }
.dashboard-home .dashboard-priorities .site-dashboard-focus {
    display: grid;
    gap: .75rem 1rem;
    align-items: center;
    grid-template-columns: auto minmax(0, 1fr) auto;
    padding: clamp(1rem, 2.4cqi, 1.5rem);
}
.dashboard-home .dashboard-priorities .site-dashboard-kicker { margin-block-end: .4rem; }
.dashboard-home .dashboard-priorities .site-dashboard-payment-reminder {
    padding: .7rem 1rem;
    background: var(--dash-surface);
    border-inline-start: 1px solid var(--dash-edge);
}
.dashboard-home .site-dashboard-payment-reminder strong { color: var(--dash-action); }
.dashboard-home .dashboard-design-link {
    display: grid;
    align-items: center;
    gap: 1rem;
    grid-template-columns: minmax(4.5rem, 30%) minmax(0, 1fr);
    border-radius: 1rem;
    padding: 1rem;
    background: var(--dash-surface);
    border: 1px solid var(--dash-edge);
    color: var(--dash-ink);
    text-decoration: none;
}
.dashboard-home .dashboard-design-link:hover { border-color: var(--dash-action); }
.dashboard-design-stills {
    display: grid;
    justify-items: center;
    isolation: isolate;
    padding: 5% 0;
    background: radial-gradient(circle, var(--dash-edge) 1px, transparent 1.5px) 0 0 / 13px 13px;
}
.dashboard-design-stills img {
    grid-area: 1 / 1;
    inline-size: 69%;
    block-size: auto;
    border-radius: .35rem;
    border: 1px solid var(--dash-edge);
    box-shadow: 0 .4rem 1rem rgb(20 18 24 / 14%);
}
.dashboard-design-stills img:nth-child(2) { transform: translateX(-19%) rotate(-8deg); }
.dashboard-design-stills img:nth-child(3) { transform: translateX(19%) rotate(8deg); }
.dashboard-design-stills img:first-child { z-index: 1; transform: translateY(4%); }
.dashboard-design-copy strong {
    display: block;
    font-size: 1rem;
    text-decoration: underline;
    text-underline-offset: .2em;
    color: var(--dash-action);
}
.dashboard-design-copy > span { display: block; font-size: .9rem; color: var(--dash-muted); margin-top: .45rem; }
@container dashboard-home (min-width: 53em) {
    .dashboard-home .dashboard-priorities:has(.dashboard-design-link) {
        grid-template-columns: minmax(0, 1.8fr) minmax(16rem, 1fr);
    }
    .dashboard-home .dashboard-priorities:has(.dashboard-design-link) .site-dashboard-payment-reminder { grid-column: 1 / -1; }
    .dashboard-home .dashboard-design-link {
        grid-template-columns: minmax(0, 1fr);
        align-content: center;
        text-align: center;
        padding: 1.25rem;
    }
    .dashboard-design-stills { max-inline-size: 23rem; justify-self: center; }
}
@container dashboard-home (max-width: 18em) {
    .dashboard-home .dashboard-design-link { grid-template-columns: minmax(0, 1fr); }
    .dashboard-design-stills { display: none; }
}
.dashboard-home .site-dashboard-payment-reminder a::after,
.dashboard-home .dashboard-address::after {
    content: "";
    flex: none;
    width: .45rem;
    height: .45rem;
    margin-inline-start: .6rem;
    border: solid currentColor;
    border-width: 0 .12rem .12rem 0;
    transform: rotate(45deg) translateY(-.12rem);
}
.dashboard-home .dashboard-service-controls {
    display: flex;
    flex-wrap: wrap;
    gap: .75rem 2rem;
    align-items: center;
    justify-content: space-between;
    margin-block-end: 1rem;
}
.dashboard-home .dashboard-service-controls .site-dashboard-service-head {
    flex: 1 1 auto;
    align-items: baseline;
    justify-content: flex-start;
}
.dashboard-home .dashboard-service-controls h2 { font-weight: 700; }
.dashboard-home .dashboard-service-controls .site-section-count {
    padding: .15rem .55rem;
    border-radius: .4rem;
    background: var(--dash-subtle);
    font-size: .8rem;
}
.dashboard-home .dashboard-find-service { flex: 1 1 21rem; min-inline-size: 0; max-inline-size: 32rem; }
.dashboard-home .site-dashboard-snapshot {
    margin: 0 0 1.2rem;
    gap: 0;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    border-radius: .8rem;
    background: var(--dash-subtle);
}
.dashboard-home .site-dashboard-snapshot > div {
    padding: .4rem 1rem .85rem;
    background: transparent;
    border: 0;
    border-radius: 0;
}
.dashboard-home .site-dashboard-snapshot > div + div { border-inline-start: 1px solid var(--dash-edge); }
.dashboard-home .site-dashboard-snapshot dd {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: .25rem .75rem;
    margin: 0;
    font-size: 1.4rem;
}
.dashboard-home .site-dashboard-snapshot dd span { margin: 0; }
.dashboard-home .site-dashboard-services-card .card-body { padding: clamp(.9rem, 2.5cqi, 1.6rem); }
.dashboard-home .dashboard-find-service .form-control { flex: 1 1 10rem; min-inline-size: 0; }
.dashboard-home .dashboard-find-service .form-label { font-size: .9rem; font-weight: 600; }
.dashboard-home .site-dashboard-service-head { flex-wrap: wrap; gap: .25rem .65rem; }
.dashboard-home .site-dashboard-service-list { grid-template-columns: repeat(auto-fit, minmax(min(100%, 23rem), 1fr)); }
.dashboard-home .site-dashboard-service { min-inline-size: 0; }
.dashboard-home .site-dashboard-service h4[id] { scroll-margin-block-start: 6rem; }
.dashboard-home .site-dashboard-service:has(h4:target) {
    outline: 2px solid var(--dash-action);
    outline-offset: 2px;
}
.dashboard-home .site-dashboard-service .site-dashboard-links { gap: .45rem; }
.dashboard-home .site-dashboard-links a { min-block-size: 44px; }
.dashboard-home .dashboard-address { gap: .2rem; }
.dashboard-home .dashboard-address bdi { min-inline-size: 0; }
.dashboard-home .dashboard-back { margin-block-start: .45rem; }

@container dashboard-home (min-width: 55em) {
    .dashboard-home .dashboard-priorities:has(.site-dashboard-focus + .site-dashboard-payment-reminder) {
        grid-template-columns: minmax(0, 2.4fr) minmax(13.5rem, 1fr);
    }
    .dashboard-home .dashboard-priorities .site-dashboard-payment-reminder {
        align-content: center;
        padding-inline: 1.4rem;
    }
    .dashboard-home .site-dashboard-payment-reminder strong { display: block; margin-block-end: .3rem; font-size: 1rem; }
}
@container dashboard-home (max-width: 41em) {
    .dashboard-home .dashboard-priorities .site-dashboard-focus { grid-template-columns: minmax(0, 1fr); }
    .dashboard-home .dashboard-priorities .site-dashboard-focus-mark { display: none; }
    .dashboard-home .dashboard-priorities .site-dashboard-focus h2 { font-size: 1.1rem; }
    .dashboard-home .dashboard-priorities .site-dashboard-payment-reminder { padding-block: .55rem .2rem; gap: 0 .75rem; }
    .dashboard-home .site-dashboard-snapshot > div { padding: .3rem .65rem .65rem; }
    .dashboard-home .site-dashboard-snapshot dt a { font-size: .8rem; gap: .3rem; }
    .dashboard-home .site-dashboard-snapshot dd { font-size: 1.2rem; }
}
@container dashboard-home (max-width: 35em) {
    .dashboard-home .site-dashboard-tabs { gap: 0 .45rem; justify-content: space-between; margin-block-end: .7rem; }
    .dashboard-home .site-dashboard-tabs a { font-size: .82rem; }
    .dashboard-home .site-dashboard-snapshot { grid-template-columns: minmax(0, 1fr); }
    .dashboard-home .site-dashboard-snapshot > div {
        display: grid;
        grid-template-columns: minmax(0, .92fr) minmax(0, 1.08fr);
        gap: .5rem;
        align-items: center;
        padding: .35rem .7rem;
    }
    .dashboard-home .site-dashboard-snapshot > div + div { border: 0; border-block-start: 1px solid var(--dash-edge); }
    .dashboard-home .site-dashboard-snapshot dt a { align-items: center; flex-direction: row; justify-content: start; }
    .dashboard-home .site-dashboard-snapshot dd { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: .55rem; }
}
@container dashboard-home (max-width: 19em) {
    .dashboard-home .site-dashboard-snapshot dd { display: block; }
    .dashboard-home .site-dashboard-snapshot dt a { flex-wrap: wrap; }
}

.dashboard-home .site-dashboard-welcome {
    background-image: radial-gradient(ellipse at 89% 35%, var(--dash-next), transparent 70%);
}
.dashboard-home .site-dashboard-welcome h2 {
    font-size: clamp(1.55rem, 4.8cqi, 2.75rem);
    max-inline-size: 21ch;
    font-weight: 750;
    letter-spacing: -.04em;
    line-height: 1.08;
    margin-block: .6rem .85rem;
    text-wrap: balance;
}
.dashboard-home .site-dashboard-welcome div > p:last-child { font-size: 1rem; max-inline-size: 46ch; }
.dashboard-home .site-dashboard-welcome-art { justify-self: center; max-inline-size: min(22rem, 85%); }
.dashboard-guide { margin-block: 1.6rem; }
.dashboard-guide h2 { font-size: 1.16rem; font-weight: 680; margin-block-end: .9rem; }
.dashboard-guide-steps {
    display: grid;
    align-items: start;
    gap: .75rem;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr));
}
.dashboard-guide details.card { display: block; min-inline-size: 0; }
.dashboard-guide summary {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: .7rem;
    min-block-size: 4.65rem;
    padding: .8rem 1rem;
    color: var(--dash-ink);
    font-size: .94rem;
    font-weight: 650;
    cursor: pointer;
    list-style: none;
    scroll-margin-block-start: 6rem;
}
.dashboard-guide summary::-webkit-details-marker { display: none; }
.dashboard-guide summary::after {
    content: "";
    inline-size: .55rem;
    block-size: .55rem;
    border: solid currentColor;
    border-width: 0 .125rem .125rem 0;
    transform: rotate(45deg);
}
.dashboard-guide details[open] summary::after { transform: rotate(225deg); }
.dashboard-guide :is(summary:focus-visible, summary:target) { outline: 2px solid var(--dash-action); outline-offset: 2px; }
.dashboard-guide :is(summary:hover, details[open] summary) { color: var(--dash-action); }
.dashboard-guide-step {
    display: grid;
    place-items: center;
    background: var(--dash-next);
    color: var(--dash-action);
    border-radius: 50%;
    inline-size: 2rem;
    aspect-ratio: 1;
    font-size: .8rem;
}
.dashboard-guide p { padding-inline: 1rem; color: var(--dash-muted); font-size: .92rem; }
.dashboard-first-billing {
    display: flex;
    flex-wrap: wrap;
    gap: .75rem 2.5rem;
    align-items: center;
    padding-inline: 1rem;
}
.dashboard-first-billing h2 { margin: 0 0 .2rem; font-size: .95rem; font-weight: 650; }
.dashboard-first-billing p { margin: 0; font-size: .9rem; color: var(--dash-muted); }
</style>
