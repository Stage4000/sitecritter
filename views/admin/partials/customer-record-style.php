<style>
.account-record { container-type: inline-size; overflow-wrap: anywhere; }
.account-record [tabindex="-1"] { scroll-margin-block-start: 5rem; }
.account-record [tabindex="-1"]:focus { outline: 3px solid var(--dash-action); outline-offset: 3px; }
.account-record :is(.record-header, .record-panel) {
    background: var(--dash-surface);
    border: 1px solid var(--dash-edge);
    border-radius: 1rem;
    padding: clamp(1rem, 2.4cqi, 1.6rem);
    margin-bottom: 1.25rem;
    min-inline-size: 0;
}
.account-record :is(.record-header, .record-label, .record-jumps, .record-actions, .record-reviews, .record-filter) {
    display: flex;
    flex-wrap: wrap;
    gap: .5rem 1rem;
    align-items: center;
}
.account-record .record-header {
    justify-content: space-between;
    gap: 1rem;
    margin: 0;
    border-radius: 1rem 1rem 0 0;
    background: linear-gradient(125deg, transparent 78%, var(--dash-next) 78% 82%, transparent 82% 83%, var(--dash-next) 83%) var(--dash-surface);
}
.account-record .record-identity { display: flex; align-items: center; gap: 1rem; min-inline-size: 0; }
.account-record .record-identity svg { flex: none; color: var(--dash-action); }
.account-record .record-label { font-size: .825rem; color: var(--dash-action); font-weight: 700; margin-bottom: .25rem; }
.account-record .record-jumps {
    background: var(--dash-surface);
    padding: .5rem clamp(.75rem, 2cqi, 1.5rem);
    gap: .25rem;
    margin-bottom: 1.25rem;
    border: 1px solid var(--dash-edge);
    border-top: 0;
    border-radius: 0 0 1rem 1rem;
}
.account-record .record-jumps a {
    flex-wrap: wrap;
    gap: .5rem;
    text-decoration: none;
    padding: .4rem .7rem;
    font-weight: 650;
    font-size: .875rem;
    border-radius: .55rem;
}
.account-record .record-jumps a:is(:hover, :focus-visible) { background: var(--dash-next); text-decoration: underline; }
.account-record .record-jumps span { background: var(--dash-subtle); color: var(--dash-ink); padding: .05rem .5rem; border-radius: 1rem; }
.account-record .record-reviews {
    color: var(--dash-danger);
    background: var(--dash-danger-paper);
    padding: .45rem 1rem;
    font-size: .9rem;
    gap: .25rem .75rem;
    border-inline-start: 4px solid currentColor;
    border-radius: .5rem;
    margin-bottom: 1.25rem;
}
.account-record .record-reviews a:not(.btn) { color: inherit; }
.account-record .record-finder {
    padding: .85rem clamp(1rem, 2.4cqi, 1.6rem);
    margin-bottom: 1rem;
    background: var(--dash-surface);
    border: 1px solid var(--dash-edge);
    border-radius: 1rem;
    min-inline-size: 0;
}
.account-record .record-finder:not([hidden]) {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.45fr);
    align-items: center;
    gap: .35rem 1rem;
}
.account-record .record-finder label { font-size: .925rem; font-weight: 700; }
.account-record .record-finder-controls { display: flex; flex-wrap: wrap; gap: .55rem; }
.account-record .record-finder-controls input { flex: 1 1 8rem; min-inline-size: 0; min-block-size: 44px; }
.account-record .record-finder-controls button { min-block-size: 44px; }
.account-record .record-finder :is(p, ul) { grid-column: 1 / -1; }
.account-record .record-finder p { font-size: .875rem; margin: 0; color: var(--dash-muted); }
.account-record .record-finder ul:empty { display: none; }
.account-record .record-finder [role=status]:empty { position: absolute; }
.account-record a.record-match-return {
    display: flex;
    align-items: center;
    max-inline-size: 100%;
    min-block-size: 44px;
    color: var(--dash-action);
    font-weight: 650;
    font-size: .875rem;
    text-underline-offset: .2em;
}
@container (width > 42rem) {
    .account-record .record-finder-controls { grid-column: 2; grid-row: 1 / 3; }
    .account-record #account-lookup-help { grid-column: 1; }
}
.account-record .record-finder ul:not(:empty) {
    display: grid;
    gap: .5rem;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr));
}
.account-record .record-finder ul a {
    display: flex;
    align-items: center;
    padding: .6rem .8rem;
    block-size: 100%;
    background: var(--dash-subtle);
    color: var(--dash-action);
    font-weight: 650;
    border-radius: .55rem;
    text-underline-offset: .2rem;
}
.account-record .record-finder :is(a, input, button):focus-visible { outline: 3px solid var(--dash-action); outline-offset: 2px; }
.account-record .record-services li:target { background: var(--dash-next); }
.account-record .record-panel h2 { font-size: 1.2rem; font-weight: 700; margin-bottom: 1rem; }
.account-record .record-services li {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr) auto;
    gap: 1rem;
    align-items: center;
}
.account-record :is(.record-item + .record-item, .record-services li + li) {
    border-top: 1px solid var(--dash-edge);
    margin-top: 1rem;
    padding-top: 1rem;
}
.account-record .record-status { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; margin: 0; }
.account-record .record-status dt { font-size: .8rem; color: var(--dash-muted); margin-bottom: .2rem; }
.account-record .record-status dd { margin: 0; }
.account-record .record-actions { font-size: .875rem; font-weight: 650; }
.account-record .record-actions [aria-current] { text-decoration-thickness: .15rem; }
.account-record .status-pill { max-inline-size: 100%; white-space: normal; line-height: 1.35; font-size: .8rem; }
.account-record :is(.status-overdue, .status-provisioning_failed, .status-activation_failed) { color: var(--dash-danger); background: var(--dash-danger-paper); }
.account-record .record-contract { container-type: inline-size; }
.account-record .record-contract .record-label { justify-content: space-between; gap: .25rem; }
.account-record .contract-rate {
    display: flex;
    align-items: baseline;
    flex-wrap: wrap;
    justify-content: space-between;
    gap: .15rem .6rem;
    padding: .5rem .75rem;
    margin: .65rem 0;
    background: var(--dash-subtle);
    color: var(--dash-ink);
    border-radius: .65rem;
    font-size: .875rem;
    font-variant-numeric: tabular-nums;
}
.account-record .contract-rate > span { font-weight: 650; }
.account-record .contract-rate strong { font-size: 1.05rem; }
.account-record .contract-rate small { font-size: inherit; flex-basis: 100%; }
.account-record .contract-warning { background: var(--dash-next); border-inline-start: 3px solid var(--dash-action); }
.account-record .contract-footer { display: flex; flex-wrap: wrap; gap: .125rem .75rem; justify-content: space-between; align-items: center; }
.account-record .contract-footer .record-status { margin: .25rem 0; font-size: .875rem; grid-template-columns: 1fr; }
@container (min-width: 25rem) {
    .account-record .contract-footer .record-status:has(div + div) { grid-template-columns: repeat(2, minmax(0,1fr)); }
}
@container (max-width: 18rem) {
    .account-record #customer-subscriptions { padding-inline: .5rem; }
    .account-record #customer-subscriptions-heading { font-size: 1rem; }
    .account-record .record-contract .contract-rate { padding: .4rem; }
    .account-record .record-contract .record-actions { margin-top: 0; }
}
.account-record .record-contract .record-actions a {
    min-height: 44px;
    display: inline-flex;
    align-items: center;
    text-underline-offset: .2rem;
}
.account-record .record-invoice-heading {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .3rem 1rem;
    margin-bottom: .65rem;
}
.account-record [data-invoice-back]:not([hidden]) + [data-invoice-directory] { display: none; }
.account-record .record-invoice-heading h2 { margin: 0; }
.account-record .record-invoice-heading a {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    flex-wrap: wrap;
    font-size: .9rem;
    font-weight: 600;
}
.account-record .record-filter {
    justify-content: space-between;
    margin-bottom: .75rem;
    padding: .75rem 1rem;
    background: var(--dash-next);
    border-radius: .65rem;
    font-size: .925rem;
}
.account-record .record-invoices { inline-size: 100%; table-layout: fixed; font-size: .9rem; font-variant-numeric: tabular-nums; }
.account-record .record-invoices :is(th, td) { padding: .6rem .5rem; }
.account-record .record-invoices th { background: var(--dash-subtle); font-size: .8rem; color: var(--dash-muted); }
.account-record .record-invoices th:nth-child(1) { width: 11%; }
.account-record .record-invoices th:nth-child(2) { width: 13%; }
.account-record .record-invoices th:nth-child(3) { width: 24%; }
.account-record .record-invoices th:nth-child(4) { width: 18%; }
.account-record .record-invoices :is(td:first-child, td:nth-child(5)) { font-weight: 700; }
.account-record .record-invoices td:nth-child(2) { text-transform: capitalize; }
.account-record .record-invoices tbody tr + tr { border-top: 1px solid var(--dash-edge); }
.account-record .record-invoices tr:target { background: var(--dash-next); }
.account-record .record-review-note { margin: .4rem 0 0; font-size: .85rem; color: var(--dash-danger); }
.account-record .record-related { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 1.25rem; }
@container (max-width: 52rem) {
    .account-record .record-services li { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: .5rem; }
    .account-record .record-actions { grid-column: 1 / -1; }
}
/* Keep heading associations and a single set of invoice values at every size. */
@container (max-width: 45rem) {
    .account-record .record-invoices thead { position: absolute; clip-path: inset(50%); height: 1px; width: 1px; overflow: hidden; }
    .account-record .record-invoices, .account-record .record-invoices tbody { display: block; }
    .account-record .record-invoices tr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); padding-block: .65rem; }
    .account-record .record-invoices td { display: block; padding: .35rem 0; min-width: 0; }
    .account-record .record-invoices td:nth-child(odd) { padding-inline-end: .5rem; }
    .account-record .record-invoices td::before { display: block; font-weight: 650; font-size: .8rem; color: var(--dash-muted); }
    .account-record .record-invoices td:nth-child(1)::before { content: "Invoice" / ""; }
    .account-record .record-invoices td:nth-child(2)::before { content: "Type" / ""; }
    .account-record .record-invoices td:nth-child(3)::before { content: "Billed service" / ""; }
    .account-record .record-invoices td:nth-child(4)::before { content: "Status" / ""; }
    .account-record .record-invoices td:nth-child(5)::before { content: "Total" / ""; }
    .account-record .record-invoices td:nth-child(6)::before { content: "Due" / ""; }
}
@container (max-width: 42rem) {
    .account-record .record-finder:not([hidden]) { grid-template-columns: minmax(0, 1fr); }
    .account-record :is(.record-jumps, .record-reviews, .record-finder) { margin-bottom: .75rem; }
    .account-record .record-invoice-heading a { justify-content: start; gap: .15rem .4rem; }
}
@container (max-width: 35rem) {
    .account-record .record-services li, .account-record .record-related { grid-template-columns: minmax(0, 1fr); }
    .account-record .record-identity svg { display: none; }
    .account-record .record-actions { margin-top: .35rem; }
    .account-record .record-jumps { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); padding-inline: .6rem; }
    .account-record .record-jumps a { padding-inline: .25rem; gap: .25rem; flex-wrap: nowrap; justify-content: space-between; }
    .account-record .record-jumps a:last-child:nth-child(odd) { grid-column: 1 / -1; }
}
@container (max-width: 18rem) {
    .account-record .record-jumps, .account-record .record-status, .account-record .record-invoices tr { grid-template-columns: minmax(0, 1fr); }
    .account-record .record-jumps a { flex-wrap: wrap; }
}
@media (forced-colors: active) {
    .account-record [tabindex="-1"]:focus { outline-color: Highlight; }
    .account-record .status-pill { border: 1px solid currentColor; }
}
</style>
