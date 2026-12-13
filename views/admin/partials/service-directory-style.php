<style>
.service-directory {
    container: directory / inline-size;
    min-width: 0;
    color: var(--dash-ink, #242126);
    overflow-wrap: anywhere;
}
.service-directory :is(header, .service-filters, .service-actions) {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: .8rem;
}
.service-directory header { justify-content: space-between; margin-bottom: 1.3rem; }
.service-directory .service-eyebrow {
    font-size: .75rem;
    font-weight: 700;
    color: var(--dash-action, #b42332);
    text-transform: uppercase;
    letter-spacing: .09em;
    margin-bottom: .3rem;
}
.service-directory h1 { font-size: clamp(1.8rem, 4vw, 2.3rem); font-weight: 750; letter-spacing: -.045em; margin: 0; }
.service-directory :is(a, input, button, select) { min-height: 44px; max-width: 100%; }
.service-directory a {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    font-weight: 600;
    text-underline-offset: .2em;
    color: var(--dash-action, #b42332);
}
.service-directory a.btn { white-space: normal; }
.service-directory :is(a, input, select, button):focus-visible { outline: 3px solid var(--dash-action, #b42332); outline-offset: 3px; }
.service-directory form, .service-records, .service-results > p:only-of-type:not([role]) {
    padding: clamp(.9rem, 2vw, 1.3rem);
    border-radius: 1rem;
    border: 1px solid var(--dash-edge, #d8d3da);
    background: var(--dash-surface, white);
}
.service-directory form { margin-bottom: 1.3rem; }
.service-filters > div { flex: 1 1 11.5rem; min-width: 0; }
.service-filters .service-query { flex: 2 1 19rem; }
.service-filters .service-actions { flex: 0 1 auto; gap: .5rem; }
.service-filters label { display: block; font-size: .875rem; font-weight: 650; margin-bottom: .35rem; }
.service-directory [role=alert] { color: var(--dash-danger, #b42338); font-weight: 600; }
.service-directory :is(.service-note, .service-plan, .service-date, [role=status]) {
    color: var(--dash-muted, #635d66);
    font-size: .875rem;
    font-weight: 400;
}
.service-records { padding: 0; }
.service-records table { width: 100%; table-layout: fixed; font-size: .94rem; }
.service-records :is(th, td) { padding: .85rem 1rem; vertical-align: middle; }
.service-records thead th, .service-caption { font-weight: 650; font-size: .83rem; color: var(--dash-muted, #635d66); }
.service-records thead th:first-child { width: 30%; }
.service-records thead th:nth-child(2) { width: 20%; }
.service-records thead th:last-child { width: 18%; }
.service-records tbody tr { border-top: 1px solid var(--dash-edge, #d8d3da); }
.service-records tbody tr:focus-within { background-color: var(--dash-next, #fff0f1); }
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
.service-records .service-plan, .service-records .service-note { margin-top: .35rem; }
.service-records .status-pill { white-space: normal; max-width: 100%; }
.service-records .service-date { font-variant-numeric: tabular-nums; }
.service-caption { display: none; }
/* Keep the reading order and table semantics when the panel leaves too little room for five columns. */
@container directory (max-width: 57rem) {
    .service-filters .service-query { flex-basis: 100%; }
    .service-records { border: 0; background: transparent; }
    .service-records table { display: block; }
    .service-records thead { position: absolute; width: 1px; height: 1px; clip-path: inset(50%); overflow: hidden; }
    .service-records tbody { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 21rem), 1fr)); }
    .service-records tbody tr {
        display: block;
        border: 1px solid var(--dash-edge, #d8d3da);
        border-radius: 1rem;
        background: var(--dash-surface, white);
        padding: .95rem;
        min-width: 0;
    }
    .service-records tbody th { display: block; padding: 0; }
    .service-records tbody td {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1.6fr);
        align-items: center;
        column-gap: .55rem;
        padding: .6rem 0;
        border-top: 1px solid var(--dash-edge, #d8d3da);
        justify-items: start;
    }
    .service-records tbody td:last-child { padding-bottom: 0; }
    .service-records .service-note { grid-column: 1 / -1; }
    .service-caption { display: inline; }
}
@container directory (max-width: 28rem) {
    .service-filters > div { flex-basis: 100%; }
    .service-filters .service-actions { width: 100%; flex-basis: 100%; }
    .service-actions .btn { flex: 1 1 auto; justify-content: center; }
}
@container directory (max-width: 17rem) {
    .service-records tbody td { grid-template-columns: minmax(0, 1fr); row-gap: .3rem; }
}
</style>
