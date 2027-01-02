<style>
    .staff-trials { container: trials / inline-size; overflow-wrap: anywhere; max-inline-size: 68rem; }
    .staff-trials .trial-admin-heading {
        padding: clamp(1rem, 3cqi, 2rem);
        margin-bottom: 1.25rem;
        border-radius: 1rem;
        border: 1px solid var(--dash-edge);
        background: linear-gradient(128deg, transparent 81%, var(--dash-next) 81%) var(--dash-surface);
    }
    .trial-admin-heading > p { color: var(--dash-action); font-weight: 700; font-size: .85rem; margin-bottom: .25rem; }
    .trial-admin-heading h1 { margin: 0; font-size: clamp(1.45rem, 4cqi, 2.15rem); font-weight: 720; }
    .trial-admin-heading nav, .trial-results-heading, .trial-record-owner {
        display: flex;
        flex-wrap: wrap;
        gap: .4rem 1.25rem;
        align-items: center;
    }
    .trial-admin-heading nav { margin-top: .5rem; }
    .staff-trials a, .staff-trials .btn {
        min-height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        max-inline-size: 100%;
        align-self: start;
        white-space: normal;
        text-underline-offset: .25rem;
        font-weight: 650;
    }
    .trial-offer-note { padding: 1rem; background: var(--dash-surface); border-inline-start: 3px solid var(--dash-action); }
    .staff-trials .trial-record-facts {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: .25rem 1rem;
        padding-top: .85rem;
        margin: 0;
        border-block-start: 1px solid var(--dash-edge);
    }
    .trial-record-facts dt { font-size: .9rem; color: var(--dash-muted); }
    .trial-record-facts dd { font-variant-numeric: tabular-nums; }
    .staff-trials .trial-invoice-review {
        border-inline-start: .2rem solid var(--dash-action);
        padding: .75rem 1rem;
        background: var(--dash-subtle);
        color: var(--dash-ink);
    }
    .staff-trials .trial-invoice-review p { margin: .35rem 0 0; }
    .staff-trials :is(.trial-record-filters, .trial-offer-controls) {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 1rem;
        align-items: end;
    }
    .staff-trials .trial-offer-controls { border-block-start: 1px solid var(--dash-edge); padding-top: 1rem; }
    .trial-offer-controls .form-check { min-height: 44px; display: flex; align-items: center; gap: .65rem; margin: 0; padding: 0; }
    .trial-offer-controls .form-check-input { margin: 0; flex: none; }
    .staff-trials .trial-offer-controls .btn { align-self: end; }
    .staff-trials :is(.form-control,.form-select) { min-height: 44px; min-width: 0; }
    .staff-trials :is(.trial-results-heading,.trial-record-owner) { justify-content: space-between; color: var(--dash-muted); }
    .trial-results-heading { margin-block: .85rem; }
    .trial-record-owner strong { color: var(--dash-ink); font-size: .9rem; padding: .4rem .75rem; border-radius: .6rem; background: var(--dash-subtle); }
    @container trials (min-width: 36rem) {
        .staff-trials .trial-record-facts { grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); }
        .staff-trials .trial-offer-controls { grid-template-columns: minmax(0, 1fr) 1.5fr auto; }
    }
    @container trials (min-width: 55rem) {
        .staff-trials .trial-record-filters { grid-template-columns: 1fr .85fr auto; }
    }
</style>
