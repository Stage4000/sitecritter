<style>
.service-directory {
    container: directory / inline-size;
    min-inline-size: 0;
    color: var(--dash-ink, #242126);
    overflow-wrap: anywhere;
    --service-gutter: clamp(.9rem, 2cqi, 1.35rem);
    --service-edge: var(--dash-edge, #d8d3da);
    --service-paper: var(--dash-surface, white);
    --service-muted: var(--dash-muted, #635d66);
    --service-accent: var(--dash-action, #b42332);
}
.service-directory :is(.service-heading, .service-actions) {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: .5rem;
}
.service-directory .service-heading {
    justify-content: space-between;
    gap: .5rem 1rem;
    padding: var(--service-gutter) var(--service-gutter) 0;
}
.service-directory .service-heading a { margin-inline-start: auto; }
.service-directory .service-heading img { block-size: 6rem; inline-size: auto; object-fit: contain; margin-block: -.8rem -.4rem; }
.service-directory .service-eyebrow {
    font-size: .75rem;
    font-weight: 700;
    color: var(--service-accent);
    text-transform: uppercase;
    letter-spacing: .09em;
    margin-bottom: .28rem;
}
.service-directory h1 { font-size: clamp(1.75rem, 4vw, 2.3rem); font-weight: 750; letter-spacing: -.04em; margin: 0; }
.service-directory :is(a, input, button, select) { min-height: 44px; max-width: 100%; scroll-margin-block: 6rem; }
.service-directory a {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    font-weight: 650;
    text-underline-offset: .22em;
    color: var(--service-accent);
}
.service-directory a.btn { white-space: normal; }
.service-directory :is(a, input, select, button):focus-visible { outline: 3px solid var(--service-accent); outline-offset: 2px; }
.service-directory :is(.service-finder, .service-records, .service-empty, .service-missing) {
    border-radius: 1rem;
    border: 1px solid var(--service-edge);
    background: var(--service-paper);
}
.service-directory :is(.service-empty, .service-missing) { padding: var(--service-gutter); }
.service-directory form {
    padding: 1rem var(--service-gutter);
}
.service-directory .service-finder {
    background: linear-gradient(124deg, transparent 81%, var(--dash-next, #fff0f1) 81% 85%, transparent 85% 86%, var(--dash-next, #fff0f1) 86%) var(--service-paper);
}
.service-directory .service-filters {
    display: grid;
    grid-template-columns: minmax(0, 1.55fr) minmax(0, 1.25fr) minmax(0, .85fr) auto;
    align-items: end;
    gap: .85rem;
}
.service-filters > div { min-width: 0; }
.service-filters label { display: block; font-size: .875rem; font-weight: 650; margin-bottom: .35rem; }
.service-directory [role=alert] { color: var(--dash-danger, #b42338); font-weight: 600; }
.service-directory :is(.service-note, .service-plan, .service-date, .service-count) {
    color: var(--service-muted);
    font-size: .875rem;
    font-weight: 400;
}
.service-directory .service-count { margin: 1rem 0 .75rem; font-variant-numeric: tabular-nums; }
.service-directory :is(.service-empty, .service-missing) { margin: 1rem 0; }
.service-directory .service-empty p { margin: 0; }
.service-records table { width: 100%; table-layout: fixed; font-size: .94rem; }
.service-records :is(th, td) { padding: .75rem .875rem; vertical-align: middle; }
.service-records thead th, .service-caption { font-weight: 650; font-size: .83rem; color: var(--service-muted); }
.service-records thead th:first-child { width: 23%; }
.service-records thead th:nth-child(3) { width: 18%; }
.service-records thead th:nth-child(4) { width: 12%; }
.service-records thead th:last-child { width: 16%; }
.service-records tbody tr { border-top: 1px solid var(--service-edge); }
.service-records tbody th { font-weight: 650; font-size: 1rem; }
.service-records tbody a { font-size: .9rem; }
.service-records .service-id {
    display: inline-block;
    font-variant-numeric: tabular-nums;
    font-size: .8rem;
    margin-inline-end: .35rem;
    padding: .12rem .45rem;
    background: var(--dash-subtle, #f0edf1);
    border-radius: .4rem;
}
.service-records :is(.service-plan, .service-note) { margin-top: .25rem; }
.service-records .status-pill { white-space: normal; max-width: 100%; }
.service-records :is(.status-provisioning_failed, .status-activation_failed) { color: var(--dash-danger); background: var(--dash-danger-paper); }
.service-records .service-date { font-variant-numeric: tabular-nums; }
.service-directory :is(.service-customer a, .service-review a:first-child) { color: inherit; }
.service-records .service-customer a { flex-wrap: wrap; align-content: center; gap: .15rem .35rem; }
.service-records .service-customer a span { font-size: .8rem; color: var(--service-muted); font-weight: 500; }
.service-records .service-review a { display: flex; }
.service-records tbody a:hover { text-decoration-thickness: .14em; }
.service-records tbody :is(.service-customer a, .service-review a):focus-visible { outline-offset: 1px; }
.service-caption { display: none; }
/* Small panels retain row and column names even when two records fit side by side. */
@container directory (max-width: 61rem) {
    .service-directory .service-filters { grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr) auto; }
    .service-filters .service-query { grid-column: 1 / -1; }
    .service-directory .service-records { border: 0; background: transparent; }
    .service-records table { display: block; }
    .service-records thead { position: absolute; width: 1px; height: 1px; clip-path: inset(50%); overflow: hidden; }
    .service-records tbody { display: grid; gap: .8rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 21rem), 1fr)); }
    .service-records tbody tr {
        display: grid;
        grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
        gap: .5rem;
        align-content: start;
        border: 1px solid var(--service-edge);
        border-radius: 1rem;
        background: var(--service-paper);
        padding: 1rem 1rem .45rem;
        min-inline-size: 0;
    }
    .service-records tbody :is(th, td) { display: block; padding: 0; min-inline-size: 0; }
    .service-records tbody :is(th, .service-customer, .service-date, .service-review) { grid-column: 1 / -1; }
    .service-records tbody :is(.service-customer, .service-date, .service-review) {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: .25rem .65rem;
    }
    .service-records tbody .service-customer { border-block: 1px solid var(--service-edge); }
    .service-records tbody .service-review { border-top: 1px solid var(--service-edge); }
    .service-caption { display: block; }
}
@container directory (max-width: 40rem) {
    .service-directory .service-heading img { display: none; }
    .service-directory .service-finder { background: var(--service-paper); }
    .service-directory .service-heading > div { display: contents; }
    .service-directory .service-heading { gap: 0 .5rem; }
    .service-directory .service-eyebrow { flex-basis: 100%; margin: 0; }
    .service-directory form { padding-block-start: .65rem; }
    .service-directory .service-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .65rem; }
    .service-filters .service-actions, .service-filters .service-launch:has(option:checked:not([value=""])) { grid-column: 1 / -1; }
    .service-filters .service-launch:has(option:checked:not([value=""])) + div { grid-column: 1 / -1; }
    .service-directory .service-actions .btn { flex: 1 1 auto; justify-content: center; }
}
@container directory (max-width: 23rem) {
    .service-directory .service-heading a { font-size: .85rem; }
    .service-directory .service-heading a span { display: none; }
    .service-directory .service-filters select { padding-inline-start: .5rem; }
}
@container directory (max-width: 18rem) {
    .service-directory .service-filters, .service-records tbody tr { grid-template-columns: minmax(0, 1fr); }
}
.service-records tbody tr:focus-within { background-color: var(--dash-next, #fff0f1); }
.service-records tbody tr:has(:target) { box-shadow: inset .22rem 0 var(--service-accent); }
.service-records tbody tr:has(:target) a:target { outline: 2px solid var(--service-accent); outline-offset: 2px; }
</style>
