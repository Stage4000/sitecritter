<style>
.site-inbox .inbox-quick-read {
    display: inline-flex; gap: .45rem; align-items: center; justify-content: center;
    margin: 0 1rem .8rem; padding: .5rem .75rem; min-height: 44px;
    border: 1px solid var(--dash-edge); border-radius: .65rem;
    font-size: .84rem; font-weight: 650; color: var(--dash-ink); background: var(--dash-surface);
}
.site-inbox .inbox-quick-read svg, .inbox-reader .reader-bar svg { color: var(--dash-action); flex: none; }
.site-inbox .site-inbox-list { container-type: inline-size; }
@container (min-width: 32rem) {
    .site-inbox .site-inbox-list > li:has(.inbox-quick-read:not([hidden])) {
        display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center;
    }
    .site-inbox .site-inbox-list > li > label { grid-column: 1 / -1; }
    .site-inbox .inbox-quick-read { margin: 0 1.25rem 0 0; }
}
.site-inbox .inbox-quick-read.has-selection { background: var(--dash-next); flex-wrap: wrap; }
.site-inbox .inbox-quick-read small { color: var(--dash-action); }
.site-inbox .inbox-quick-read:hover { border-color: var(--dash-action); background: var(--dash-next); }
html:has(.inbox-reader[open]) { overflow: hidden; }
.site-inbox .inbox-reader {
    --reader-pad: clamp(1rem, 3vw, 2rem);
    color: var(--dash-ink); background: var(--dash-surface);
    width: min(68rem, 96vw); height: min(49rem, 92dvh);
    max-width: 100%; max-height: 100%; margin: auto; padding: 0;
    border: 1px solid var(--dash-edge); border-radius: 1.25rem;
    box-shadow: 0 1.5rem 5rem #10071340; overflow-wrap: anywhere;
}
.site-inbox .inbox-reader[open] { display: grid; grid-template-rows: auto minmax(0, 1fr); grid-template-columns: minmax(0, 1fr); container-type: inline-size; }
.inbox-reader::backdrop { background: rgb(14 10 18 / .60); }
.site-inbox .inbox-reader [hidden], .site-inbox .inbox-quick-read[hidden] { display: none !important; }
.inbox-reader :is(button, .btn) { min-height: 44px; font-weight: 600; }
.inbox-reader button:not(.btn) {
    padding: .4rem .75rem; min-width: 44px; border: 1px solid transparent;
    border-radius: .65rem; background: transparent; color: inherit; font-size: .9rem;
}
.inbox-reader button:not(.btn):hover { background: var(--dash-subtle); }
.inbox-reader button[aria-disabled="true"] { opacity: .4; cursor: default; }
.inbox-reader :is(button, input, a, [tabindex]):focus-visible, .site-inbox .inbox-quick-read:focus-visible {
    outline: 3px solid var(--dash-action); outline-offset: -3px;
}
.inbox-reader .reader-bar, .inbox-reader .reader-actions, .inbox-reader .reader-toolbar {
    display: flex; align-items: center; gap: .7rem; padding: .65rem 1.25rem; border-bottom: 1px solid var(--dash-edge);
}
.inbox-reader .reader-bar h2 { margin: 0; font-size: 1.1rem; font-weight: 700; letter-spacing: -.035em; min-width: 0; }
.inbox-reader .reader-website {
    border-left: 1px solid var(--dash-edge); padding-left: .8rem; color: var(--dash-muted);
    text-overflow: ellipsis; white-space: nowrap; overflow: hidden; font-size: .9rem;
}
.inbox-reader [data-close] { margin-inline-start: auto; }
.inbox-reader .reader-workspace {
    display: grid; grid-template-columns: minmax(14rem, 31%) minmax(0, 1fr);
    grid-template-rows: auto minmax(0, 1fr) auto;
    grid-template-areas: "list toolbar" "list pane" "list actions";
}
.inbox-reader .reader-toolbar { grid-area: toolbar; gap: .4rem; padding-block: .5rem; }
.inbox-reader .reader-toolbar [data-list] { display: none; }
.inbox-reader [data-position] { flex: 1; font-size: .875rem; font-weight: 600; color: var(--dash-muted); font-variant-numeric: tabular-nums; }
.inbox-reader .reader-toolbar button:not(.btn) { border-color: var(--dash-edge); }
.inbox-reader .reader-toolbar button span { font-size: 1.25rem; line-height: 1; }
.inbox-reader :is(#reader-list, .reader-pane, form) { overflow: auto; overscroll-behavior: contain; }
.inbox-reader #reader-list { grid-area: list; background: var(--dash-canvas); border-inline-end: 1px solid var(--dash-edge); }
.inbox-reader #reader-list button {
    display: grid; gap: .3rem; width: 100%; text-align: start; padding: 1.1rem 1.25rem;
    border-radius: 0; border: 0; border-bottom: 1px solid var(--dash-edge); font-weight: 400;
}
.inbox-reader #reader-list button[aria-current] { background: var(--dash-next); box-shadow: inset 4px 0 var(--dash-action); }
.inbox-reader #reader-list button strong { color: var(--dash-ink); font-size: .95rem; }
.inbox-reader #reader-list button span { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; color: var(--dash-muted); }
.inbox-reader #reader-list button small { color: var(--dash-action); font-weight: 700; }
.inbox-reader .reader-pane { grid-area: pane; padding: var(--reader-pad); }
.inbox-reader .reader-sender { display: flex; align-items: center; gap: .9rem; }
.inbox-reader .reader-avatar {
    display: grid; place-items: center; background: var(--dash-next); color: var(--dash-action);
    border-radius: 50%; font-size: 1.3rem; font-weight: 750; text-transform: uppercase;
    width: 3.1rem; height: 3.1rem; flex: none;
}
.inbox-reader h3 { font-size: 1.35rem; line-height: 1.25; margin: 0; font-weight: 700; letter-spacing: -.035em; }
.inbox-reader [data-received], .inbox-reader .reader-source, .inbox-reader .reader-alert { color: var(--dash-muted); font-size: .85rem; }
.inbox-reader .reader-source { display: flex; gap: .5rem .8rem; align-items: baseline; flex-wrap: wrap; margin-top: 1.25rem; }
.inbox-reader [data-review] { padding: .2rem .6rem; border-radius: .4rem; background: var(--dash-subtle); font-size: .8rem; }
.inbox-reader [data-review].needs-review { color: var(--dash-action); background: var(--dash-next); }
.inbox-reader [data-body] { margin: 1.2rem 0; line-height: 1.75; font-size: 1.05rem; white-space: pre-wrap; }
.inbox-reader .reader-contact {
    display: flex; flex-direction: column; align-items: flex-start; gap: .15rem; padding: 1rem 1.15rem;
    background: var(--dash-canvas); border: 1px solid var(--dash-edge); border-radius: .85rem; font-size: .92rem;
}
.inbox-reader .reader-contact bdi:empty { display: none; }
.inbox-reader .reader-alert { margin: 1.25rem 0 .25rem; }
.inbox-reader .reader-alert strong { display: block; color: var(--dash-ink); }
.inbox-reader a { display: inline-block; padding-block: .65rem; min-height: 44px; color: var(--dash-action); font-size: .9rem; text-decoration: none; font-weight: 650; }
.inbox-reader a:hover { text-decoration: underline; }
.inbox-reader .reader-actions {
    grid-area: actions; justify-content: space-between; border: 0; border-top: 1px solid var(--dash-edge);
    padding: .8rem var(--reader-pad); flex-wrap: wrap;
}
.inbox-reader form h3[tabindex]:focus-visible { outline-offset: .35rem; }
.inbox-reader .reader-actions label { display: flex; gap: .6rem; align-items: center; min-height: 44px; cursor: pointer; font-weight: 600; }
.inbox-reader .reader-actions input { margin: 0; }
.inbox-reader .reader-actions .btn { white-space: normal; }
.inbox-reader form { padding: var(--reader-pad); width: min(100%, 44rem); margin-inline: auto; }
.inbox-reader form h3 { margin: 1rem 0 .5rem; font-size: 1.55rem; }
.inbox-reader form p, .inbox-reader form li span { display: block; color: var(--dash-muted); font-size: .9rem; }
.inbox-reader form ul { list-style: none; margin: 1.25rem 0; padding: 0; border-top: 1px solid var(--dash-edge); }
.inbox-reader form li { border-bottom: 1px solid var(--dash-edge); display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .8rem 0; }
.inbox-reader form button:not(.btn) { color: var(--dash-action); }
.inbox-reader .reader-submit { display: flex; flex-wrap: wrap; gap: .6rem; }
@media (max-width: 47rem) {
    .site-inbox .inbox-reader { border-radius: 0; border: 0; width: 100%; height: 100dvh; }
    .inbox-reader .reader-workspace { grid-template-columns: minmax(0, 1fr); grid-template-areas: "toolbar" "pane" "actions"; }
    .inbox-reader .reader-toolbar [data-list] { display: block; }
    .inbox-reader #reader-list { grid-area: pane; border: 0; }
    .inbox-reader .reader-website { display: none; }
    .inbox-reader .reader-bar, .inbox-reader .reader-toolbar, .inbox-reader .reader-actions { padding: .45rem .8rem; }
    .inbox-reader [data-position] { text-align: center; }
    .inbox-reader .reader-actions { gap: .35rem; padding-bottom: max(.45rem, env(safe-area-inset-bottom)); }
    .inbox-reader .reader-actions .btn { font-size: .875rem; padding-inline: .7rem; }
    .inbox-reader .reader-submit .btn { width: 100%; }
}
@container (max-width: 18rem) {
    .inbox-reader .reader-bar > svg, .inbox-reader .reader-avatar { display: none; }
    .inbox-reader .reader-bar, .inbox-reader .reader-toolbar, .inbox-reader .reader-actions { gap: .25rem; padding: .3rem .45rem; }
    .inbox-reader .reader-bar h2 { font-size: .9rem; }
    .inbox-reader .reader-toolbar { display: grid; grid-template-columns: auto 1fr 1fr; }
    .inbox-reader [data-position] { grid-column: 1 / -1; grid-row: 1; font-size: .8rem; }
    .inbox-reader .reader-toolbar button:not(.btn), .inbox-reader [data-close] { padding: .15rem; }
    .inbox-reader .reader-pane, .inbox-reader .reader-contact, .inbox-reader form { padding: .55rem; }
    .inbox-reader form li { flex-wrap: wrap; }
    .inbox-reader .reader-actions .btn { width: 100%; padding: .3rem; }
}
@media (forced-colors: active) {
    .inbox-reader #reader-list button[aria-current] { border-left: 4px solid Highlight; }
}
</style>
