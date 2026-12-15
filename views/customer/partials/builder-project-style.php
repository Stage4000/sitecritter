<style>
    .site-workspace.project-check {
        max-width: 69rem;
        padding-block: .75rem 2.5rem;
        color: var(--dash-ink);
        overflow-wrap: anywhere;
        container-type: inline-size;
    }
    .project-check :is(.project-back, .project-link, .btn) {
        display: inline-flex;
        align-items: center;
        gap: .45rem;
        min-height: 44px;
        max-width: 100%;
        white-space: normal;
    }
    .project-check .project-back { font-size: .9rem; text-decoration: none; font-weight: 600; }
    .project-check .project-back:is(:hover,:focus-visible) { text-decoration: underline; }
    .project-check .project-heading {
        position: relative;
        isolation: isolate;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        margin-block: .5rem 1rem;
        padding: 1.35rem clamp(1rem, 4cqi, 2.25rem);
        border-radius: 1.2rem;
        background: var(--dash-next);
    }
    .project-check .project-heading::after {
        content: "";
        position: absolute;
        inset: 0 0 0 60%;
        z-index: -1;
        border-radius: inherit;
        background: radial-gradient(circle 5rem at 60% 45%, var(--dash-surface) 99%, transparent),
            radial-gradient(color-mix(in srgb, var(--dash-action) 25%, transparent) 1px, transparent 1.5px) 0 0 / .8rem .8rem;
        mask-image: linear-gradient(90deg, transparent, black 40%);
    }
    .project-check .project-heading img { flex: 0 0 auto; width: min(24%, 14rem); height: auto; }
    .project-check .project-heading div { min-width: 0; }
    .project-check .project-heading h1 {
        font-size: clamp(1.55rem, 3.8cqi, 2.35rem);
        letter-spacing: -.035em;
        line-height: 1.13;
        margin-bottom: .65rem;
    }
    .project-check .project-heading strong { display: inline-block; max-width: 100%; }
    .project-check :is(h1,h2,h3) { color: var(--dash-ink); font-weight: 700; }
    .project-check .project-label {
        color: var(--dash-action);
        margin-bottom: .65rem;
        text-transform: uppercase;
        font-size: .75rem;
        letter-spacing: .08em;
        font-weight: 700;
    }
    .project-check .project-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.22fr) minmax(0, 1fr);
        gap: 1rem;
        margin-bottom: 1rem;
    }
    .project-check .project-pane {
        min-width: 0;
        padding: clamp(1rem, 3cqi, 2rem);
        border: 1px solid var(--dash-edge);
        border-radius: 1rem;
        background: var(--dash-surface);
        box-shadow: 0 2px 4px #200d1706;
    }
    .project-check .project-pane > :last-child { margin-bottom: 0; }
    .project-check .project-pane :is(p:not(.project-label, .alert), li, dt) {
        color: var(--dash-muted);
        font-size: .94rem;
        line-height: 1.55;
    }
    .project-check .project-pane .form-label { color: var(--dash-ink); font-weight: 650; }
    .project-check .project-pane input[type=file] {
        width: 100%;
        min-width: 0;
        max-width: 100%;
        min-height: 50px;
        padding: .8rem;
        background: var(--dash-canvas);
        color: var(--dash-ink);
        font-size: .95rem;
        border-radius: .7rem;
        text-overflow: ellipsis;
    }
    .project-check .project-pane input[type=file]::file-selector-button {
        font: inherit;
        font-weight: 600;
        min-height: 50px;
        margin: -.8rem .65rem -.8rem -.8rem;
        padding: .8rem;
        color: var(--dash-action);
        background-color: var(--dash-next);
        border-right: 1px solid var(--dash-edge);
    }
    .project-check .project-pane input[type=file]:focus-visible { outline-offset: 3px; }
    .project-check .project-feedback { margin: .6rem 0; font-weight: 600; }
    .project-check .project-feedback:empty { margin: 0; }
    .project-check .project-pane input[aria-invalid=true] { border-color: var(--dash-action); }
    .project-check .project-pane input[aria-invalid=true] + p.project-feedback { color: var(--dash-action); }
    .project-check .project-pane .project-limit { margin-top: .6rem; font-size: .86rem; }
    .project-check .project-upload button { margin-top: .6rem; }
    .project-check .project-note { border-top: 1px solid var(--dash-edge); padding-top: .8rem; margin-top: 1rem; }
    .project-check .project-formats ul { list-style: none; margin: 0; padding: 0; }
    .project-check .project-formats li { padding-top: .5rem; }
    .project-check .project-formats li + li { border-top: 1px solid var(--dash-edge); margin-top: .9rem; padding-top: .9rem; }
    .project-check .project-formats strong { color: var(--dash-ink); }
    .project-check .project-totals {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 8rem), 1fr));
        gap: .75rem;
        margin-bottom: 1.35rem;
    }
    .project-check .project-totals div { padding: .85rem; background: var(--dash-next); border-radius: .75rem; }
    .project-check .project-totals dd { font-weight: 700; color: var(--dash-action); font-size: 1.7rem; line-height: 1.3; }
    .project-check .project-omissions > div {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: .25rem .75rem;
        border-bottom: 1px solid var(--dash-edge);
        padding-block: .45rem;
    }
    .project-check dd { margin: 0; font-weight: 650; font-variant-numeric: tabular-nums; }
    .project-check dt { font-weight: 500; }
    .project-check .project-limits { padding-block: .4rem; }
    .project-check .project-limits summary { padding: .65rem 0; cursor: pointer; min-height: 44px; font-weight: 650; }
    .project-check .project-limits[open] { padding-bottom: 1rem; }
    @container (max-width: 51rem) {
        .project-check .project-grid { grid-template-columns: minmax(0, 1fr); }
    }
    @container (max-width: 32rem) {
        .project-check .project-heading { padding: 1rem; }
        .project-check .project-heading img { display: none; }
        .project-check .project-heading::after { background: radial-gradient(color-mix(in srgb, var(--dash-action) 18%, transparent) 1px, transparent 1.5px) 0 0 / .8rem .8rem; }
        .project-check .project-pane .btn { width: 100%; justify-content: center; }
    }
    @media (forced-colors: active) {
        .project-check .project-pane, .project-check .project-totals div { border: 1px solid CanvasText; }
    }
</style>
