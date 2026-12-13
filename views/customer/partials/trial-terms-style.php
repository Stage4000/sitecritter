<style>
    .site-trial-page {
        container: trial / inline-size;
        overflow-wrap: anywhere;
        --trial-gutter: clamp(1rem, 3vw, 1.65rem);
    }
    .site-trial-page .site-trial-heading {
        background: linear-gradient(125deg, transparent 77%, var(--dash-next) 77%) var(--dash-surface);
        border: 1px solid var(--dash-edge);
        border-radius: 1rem;
        padding: var(--trial-gutter);
    }
    .site-trial-page .site-trial-heading > :last-child { margin: 0; font-size: 1rem; color: var(--dash-muted); }
    .site-trial-page .trial-card {
        margin-top: 1rem;
        border-radius: 1rem;
        background: var(--dash-surface);
        border: 1px solid var(--dash-edge);
        padding: var(--trial-gutter);
    }
    .site-trial-page .trial-card h2 { font-size: 1.18rem; font-weight: 700; margin-bottom: .75rem; }
    .site-trial-page .trial-card > :last-child { margin-bottom: 0; }
    .site-trial-page .trial-stages { list-style: none; counter-reset: stage; padding: 0; }
    .site-trial-page .trial-stages li {
        display: grid;
        grid-template-columns: 2.25rem minmax(0, 1fr);
        gap: .25rem .85rem;
        align-items: start;
        margin-top: 1rem;
    }
    .site-trial-page .trial-stages li + li { border-top: 1px solid var(--dash-edge); padding-top: 1rem; }
    .site-trial-page .trial-stages li::before {
        content: counter(stage, decimal-leading-zero);
        counter-increment: stage;
        grid-row: span 2;
        color: var(--dash-action);
        background: var(--dash-next);
        font-size: .875rem;
        font-weight: 700;
        text-align: center;
        line-height: 2.25rem;
        border-radius: .65rem;
    }
    .site-trial-page .trial-stages h3 { font-size: 1rem; font-weight: 700; margin: 0; }
    .site-trial-page .trial-stages p { margin: 0; }
    .site-trial-page .trial-stages strong { font-variant-numeric: tabular-nums; }
    .site-trial-page .form-check {
        padding: 0;
        display: grid;
        grid-template-columns: 1.25rem minmax(0,1fr);
        gap: .75rem;
    }
    .site-trial-page .form-check-input { float: none; width: 1.25rem; height: 1.25rem; margin: .15rem 0 0; }
    .site-trial-page .form-check-label { min-block-size: 44px; cursor: pointer; }
    .site-trial-page .btn, .site-trial-page > nav a {
        min-height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        max-inline-size: 100%;
        white-space: normal;
        text-align: center;
    }
    .site-trial-page > [role=status] { border-inline-start: 3px solid var(--dash-action); padding-inline-start: 1rem; }
    .site-trial-page .site-trial-terms-summary { font-variant-numeric: tabular-nums; }
    @container trial (min-width: 36rem) {
        .site-trial-page .site-trial-terms-summary { display: grid; grid-template-columns: 1fr 1fr; gap: .65rem; }
        .site-trial-page .site-trial-terms-summary dd { margin: 0; font-weight: 650; }
    }
    @container trial (max-width: 28rem) {
        .site-trial-page form .btn { width: 100%; }
        .site-trial-page .trial-stages p { grid-column: 1 / -1; }
        .site-trial-page .trial-stages li::before { grid-row: 1; }
        .site-trial-page .trial-stages h3 { align-self: center; }
    }
</style>
