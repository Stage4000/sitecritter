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
        gap: .7rem;
        background: linear-gradient(123deg, transparent 77%, var(--dash-next) 77% 83%, transparent 83% 85%, var(--dash-next) 85%) var(--dash-surface);
        padding: clamp(1rem, 2cqi, 1.5rem);
        border: 1px solid var(--dash-edge);
        border-radius: 1rem 1rem 0 0;
    }
    .service-record-heading > div { min-inline-size: 0; }
    .service-record-heading .alert { flex-basis: 100%; }
    .service-record-heading h1 { margin: 0 0 .4rem; font-weight: 720; font-size: clamp(1.45rem, 4cqi, 2.15rem); }
    .service-record-id {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: .2rem .8rem;
        color: var(--dash-action);
        font-size: .825rem;
        font-weight: 700;
        margin-bottom: .3rem;
    }
    .service-record-id span { color: var(--dash-muted); font-weight: 500; font-variant-numeric: tabular-nums; }
    .service-record-state {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr));
        gap: 1rem;
        margin: 0;
        padding: .875rem clamp(1rem, 2cqi, 1.5rem);
        border: 1px solid var(--dash-edge);
        border-block-start: 0;
        background: var(--dash-surface);
    }
    .service-record-state dt { color: var(--dash-muted); font-size: .8rem; }
    .service-record-state dd { font-weight: 650; margin-block: .3rem 0; }
    .service-record-state .status-pill { max-inline-size: 100%; white-space: normal; }
    .service-record-jumps, .service-step-return { display: flex; align-items: center; flex-wrap: wrap; }
    .service-record-jumps {
        gap: .15rem;
        padding: .3rem clamp(.5rem, 1.4cqi, 1rem);
        margin-bottom: 1rem;
        border: 1px solid var(--dash-edge);
        border-block-start: 0;
        border-radius: 0 0 1rem 1rem;
        background: var(--dash-subtle);
    }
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
    .staff-service-record .service-record-jumps a:hover { background: var(--dash-surface); }
    .service-setup-context { display: none; }
    #provisioning-steps:target + .service-setup-context {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .3rem .75rem;
        padding: .3rem .75rem;
        margin-bottom: .75rem;
        border-radius: .55rem;
        background: var(--dash-next);
    }
    .staff-service-record :is(.service-setup-context :is(a, button), .service-operations a.site-link) {
        display: inline-flex;
        align-items: center;
        min-block-size: 44px;
        max-inline-size: 100%;
        color: var(--dash-action);
        font-weight: 650;
        font-size: .9rem;
        text-underline-offset: .2em;
    }
    .service-setup-context button { border: 0; background: transparent; text-decoration: underline; padding: 0; }
    .service-setup-context > div { min-inline-size: 0; }
    .service-setup-context p { font-size: .875rem; margin: 0 0 .3rem; color: var(--dash-ink); }
    .staff-service-record .service-record-sections h2, .staff-service-record .service-operations h2 { font-weight: 700; }
    .staff-service-record :is(.status-provisioning_failed, .status-activation_failed) { color: var(--dash-danger); background: var(--dash-danger-paper); }
    .staff-service-record [tabindex="-1"] { scroll-margin-block-start: 5rem; }
    .staff-service-record [tabindex="-1"]:focus { outline: 3px solid var(--dash-action); outline-offset: 3px; }
    .service-record-sections {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1.25rem;
        align-items: start;
    }
    .service-more { min-inline-size: 0; }
    .service-more summary {
        display: flex;
        flex-wrap: wrap;
        gap: .25rem .5rem;
        align-items: center;
        min-block-size: 44px;
        padding: .6rem .75rem;
        color: var(--dash-action);
        background: var(--dash-next);
        border: 1px solid var(--dash-edge);
        border-radius: .75rem;
        cursor: pointer;
        font-weight: 650;
        overflow-wrap: anywhere;
    }
    .service-more summary::-webkit-details-marker { display: none; }
    .service-more summary:hover { border-color: currentColor; }
    .service-more summary:focus-visible { outline: 3px solid currentColor; outline-offset: 3px; }
    .service-more summary > span:last-child { font-size: .875rem; font-weight: 500; color: var(--dash-ink); }
    .service-more summary::after {
        content: "";
        inline-size: .55rem;
        block-size: .55rem;
        margin-inline: auto .25rem;
        border-inline-end: 2px solid;
        border-block-end: 2px solid;
        transform: translateY(-20%) rotate(45deg);
    }
    .service-more[open] summary::after { transform: translateY(20%) rotate(225deg); }
    .service-more[open] summary { margin-block-end: 1rem; }
    .service-more:not([open]) .record-hide, .service-more[open] .record-show { display: none; }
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
        .service-record-state { gap: .5rem; grid-template-columns: minmax(0, 1fr); }
        .staff-service-record .service-record-jumps a { padding-inline: .4rem; }
        .service-record-state > div { display: flex; flex-wrap: wrap; align-items: baseline; gap: .25rem .8rem; justify-content: space-between; }
        .service-record-state dd { margin: 0; }
    }
    @container service (max-width: 10rem) {
        .staff-service-record .service-record-heading { padding-inline: min(1rem, 7cqi); }
        .staff-service-record #provisioning-steps ~ .vstack > .border { padding-inline: min(1rem, 6cqi) !important; }
    }
    @container (max-width: 10rem) {
        .restore-history-card .restore-history-record { padding-inline: .5rem !important; }
        .restore-history-card .restore-execution-warning { padding-inline: .45rem; }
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
        .staff-service-record .service-record-sections .offsite-copy-table tbody th {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: .18rem .75rem;
            padding: .3rem 0;
            border: 0;
        }
        .service-record-sections .record-label { display: block; font-size: .8rem; color: var(--dash-muted); font-weight: 650; }
    }
    @container (min-width: 20rem) and (max-width: 36rem) {
        .staff-service-record .service-record-sections :is(.table td:not([colspan]), .offsite-copy-table tbody th) {
            grid-template-columns: 6rem minmax(0, 1fr);
        }
    }
</style>
