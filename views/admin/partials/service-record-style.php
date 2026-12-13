<style>
    .staff-service-record {
        container: service / inline-size;
        overflow-wrap: anywhere;
    }
    .staff-service-record .service-record-heading {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        background: linear-gradient(123deg, transparent 83%, var(--dash-next) 83%) var(--dash-surface);
        padding: clamp(1rem, 3cqi, 2rem);
        border: 1px solid var(--dash-edge);
        border-radius: 1rem 1rem 0 0;
    }
    .service-record-heading > div { min-inline-size: 0; }
    .service-record-heading h1 { margin: 0 0 .4rem; font-weight: 720; font-size: clamp(1.45rem, 4cqi, 2.15rem); }
    .service-record-id { color: var(--dash-action); font-size: .825rem; font-weight: 700; margin-bottom: .3rem; }
    .service-record-state {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr));
        gap: 1rem;
        margin: 0;
        padding: 1rem clamp(1rem, 3cqi, 2rem);
        border: 1px solid var(--dash-edge);
        border-block-start: 0;
        border-radius: 0 0 1rem 1rem;
        background: var(--dash-surface);
    }
    .service-record-state dt { color: var(--dash-muted); font-size: .8rem; }
    .service-record-state dd { font-weight: 650; margin-block: .3rem 0; }
    .service-record-state .status-pill { max-inline-size: 100%; white-space: normal; }
    .service-record-jumps, .service-step-return { display: flex; align-items: center; flex-wrap: wrap; }
    .service-record-jumps { gap: .25rem; margin-block: .75rem 1rem; }
    .service-step-return { gap: .25rem .75rem; margin-top: .75rem; border-top: 1px solid var(--dash-edge); }
    .service-step-return span { font-size: .875rem; color: var(--dash-muted); }
    .staff-service-record :is(.service-step-return,.service-record-jumps) a {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        padding: .5rem;
        min-block-size: 44px;
        color: var(--dash-ink);
        font-size: .875rem;
        font-weight: 650;
        text-underline-offset: .25rem;
        border-radius: .5rem;
    }
    .staff-service-record .service-record-jumps .service-failures {
        color: var(--dash-action);
        background: var(--dash-next);
        padding-inline: .75rem;
    }
    .staff-service-record .service-record-jumps a:hover { background: var(--dash-subtle); }
    .staff-service-record [tabindex="-1"] { scroll-margin-block-start: 5rem; }
    .staff-service-record [tabindex="-1"]:focus { outline: 3px solid var(--dash-action); outline-offset: 3px; }
    .service-record-sections {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1.25rem;
    }
    .service-record-group { display: contents; }
    .service-record-group > .card { margin: 0 !important; }
    .service-record-sections .card-body { min-inline-size: 0; container-type: inline-size; }
    .service-record-sections :is(code, .fw-semibold) { overflow-wrap: anywhere; white-space: normal; }
    .service-record-sections .d-flex { flex-wrap: wrap; gap: .5rem; }
    .service-record-sections .d-flex > * { min-inline-size: 0; }
    .staff-service-record .service-record-sections .table { min-inline-size: 0; table-layout: fixed; }
    .staff-service-record .service-record-sections .table :is(th, td) { overflow-wrap: anywhere; white-space: normal; }
    .service-record-sections .record-label { display: none; }
    @container service (min-width: 60rem) {
        .service-record-sections { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @container service (max-width: 30rem) {
        .service-record-state { gap: .6rem; grid-template-columns: 1fr; }
        .service-record-state > div { display: flex; flex-wrap: wrap; align-items: baseline; gap: .25rem .8rem; justify-content: space-between; }
        .service-record-state dd { margin: 0; }
    }
    @container (max-width: 36rem) {
        .service-record-sections :is(table, tbody, tr) { display: block; }
        .service-record-sections thead {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip-path: inset(50%);
        }
        .service-record-sections tr { padding-block: .6rem; border-block-start: 1px solid var(--dash-edge); }
        .staff-service-record .service-record-sections .table td {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: .18rem .75rem;
            padding: .3rem 0;
            border: 0;
        }
        .service-record-sections .record-label { display: block; font-size: .8rem; color: var(--dash-muted); font-weight: 650; }
    }
    @container (min-width: 20rem) and (max-width: 36rem) {
        .staff-service-record .service-record-sections .table td:not([colspan]) {
            grid-template-columns: 6rem minmax(0, 1fr);
        }
    }
</style>
