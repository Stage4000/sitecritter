<style>
    .publication-workspace .release-choices {
        container: choices / inline-size;
        margin-block: 1.5rem 1rem;
        border-top: 1px solid var(--builder-stage-edge);
        padding-block-start: 1.5rem;
        scroll-margin-top: 1rem;
    }
    .release-choices :is(.choice-tools, .choice-actions, .choice-issues li) {
        display: flex;
        align-items: end;
        flex-wrap: wrap;
        gap: .75rem;
        margin-bottom: 1rem;
    }
    .publication-workspace .choice-tools label { flex: 1 1 11rem; min-width: 0; margin: 0; }
    .release-choices #choice-title {
        display: flex; align-items: center; gap: .6rem;
        font-size: 1.35rem; font-weight: 700; letter-spacing: -.02em;
    }
    .release-choices #choice-title svg { color: var(--builder-stage-accent); flex-shrink: 0; }
    .publication-workspace .choice-tools label:first-child { flex-grow: 2; }
    .choice-tools :is(input, select) { margin-top: .35rem; }
    .publication-workspace .choice-tools button { margin: 0; }
    .release-choices fieldset { min-width: 0; }
    .release-choices legend { font-size: 1rem; float: none; font-weight: 700; margin: 0; }
    .release-choices .choice-count { margin: .25rem 0 .75rem; font-variant-numeric: tabular-nums; }
    .release-choices :is(.choice-list, .choice-issues) { list-style: none; margin: 0 0 1rem; padding: 0; }
    .release-choices .choice-list {
        margin-top: .65rem;
        background: var(--builder-stage-surface);
        border: 1px solid var(--builder-stage-edge);
        border-radius: .8rem;
    }
    .choice-list:not(:has(li:not([hidden]))) { display: none; }
    .release-choices .choice-list li { margin: 0; padding: 0; }
    .choice-list li:not([hidden]) ~ li { border-top: 1px solid var(--builder-stage-edge); }
    .publication-workspace .choice-list label:has(input[type=checkbox]) {
        cursor: pointer;
        display: grid !important;
        grid-template-columns: auto minmax(0, 1fr) auto;
        gap: .4rem .8rem;
        margin: 0;
        padding: .75rem;
    }
    .publication-workspace .choice-list label:has(input:disabled) { cursor: default; }
    .choice-list label:is(:hover,:focus-within,:has(:checked)):not(:has(input:disabled)) {
        background: var(--builder-stage-next);
        box-shadow: inset 3px 0 var(--builder-stage-accent);
        border-radius: .45rem;
    }
    .choice-list input, .choice-report, #release-check-choices { scroll-margin-block: 3rem; }
    .choice-copy { display: flex; flex-wrap: wrap; gap: .15rem .65rem; min-width: 0; align-items: baseline; }
    .choice-copy :is(code, strong) { min-width: 0; }
    .choice-note {
        display: flex; flex-wrap: wrap; gap: .15rem .75rem; width: 100%;
        font-weight: 400; font-size: .875rem;
    }
    .choice-note:empty { display: none; }
    .choice-note span { min-width: 0; }
    .choice-note span + span { border-inline-start: 1px solid var(--builder-stage-edge); padding-inline-start: .75rem; }
    .choice-state { font-size: .875rem; font-weight: 650; text-align: end; }
    .choice-state :is(.choice-leave, small), .choice-list label:has(:checked) .choice-keep { display: none; }
    .choice-list label:has(:checked) .choice-leave,
    .choice-list [data-saved="1"]:not(:has(:checked)) small,
    .choice-list [data-saved="0"]:has(:checked) small {
        display: block;
        color: var(--builder-stage-accent);
        font-size: inherit;
    }
    .choice-jump { display: inline-flex; align-items: center; gap: .4rem; margin-bottom: .6rem; }
    .release-choices .choice-report, .release-choices [data-choice-outdated] {
        padding: var(--release-space);
        margin-block: 1.25rem;
        border-inline-start: .25rem solid var(--builder-stage-accent);
        background: var(--builder-stage-next);
        border-radius: .25rem .75rem .75rem .25rem;
    }
    .choice-report h4 { font-size: 1.25rem; margin: .45rem 0; }
    .choice-report p:last-child { margin-bottom: 0; }
    .choice-report .choice-issues li { padding-block: .8rem; align-items: center; border-top: 1px solid var(--builder-stage-edge); }
    .choice-issues li > div { flex: 1 1 20rem; min-width: 0; }
    .choice-issues code { display: block; margin-block: .25rem; }
    .choice-issues a { display: inline-flex; align-items: center; font-weight: 700; }
    .release-choices [hidden] { display: none !important; }
    @container choices (max-width: 25rem) {
        .publication-workspace .choice-list label:has(input[type=checkbox]) {
            grid-template-columns: auto minmax(0, 1fr);
            padding: min(.65rem, 10px);
            gap: .4rem min(.6rem, 10px);
        }
        .choice-state { display: flex; grid-column: 2; gap: .25rem .6rem; flex-wrap: wrap; text-align: start; }
        .choice-tools button, .choice-actions button { width: 100%; }
        .choice-note span { flex-basis: 100%; }
        .choice-note span + span { border: 0; padding: 0; }
    }
    @container choices (max-width: 12rem) {
        .publication-workspace .choice-list label:has(input[type=checkbox]) {
            display: flex !important;
            flex-wrap: wrap;
            gap: .3rem 6px;
            padding-inline: 6px;
        }
        .choice-copy { order: 1; flex-basis: 100%; }
        .choice-state { flex: 0 0 max-content; max-width: 100%; }
        .release-choices #choice-title svg { display: none; }
        .release-choices .choice-report { padding: 8px; }
        .choice-tools :is(input, select), .release-choices .btn { padding-inline: 6px; }
        .choice-tools select { padding-inline-end: 28px; }
    }
</style>
