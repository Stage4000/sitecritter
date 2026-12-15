<style>
    .site-trial-page {
        container: trial / inline-size;
        overflow-wrap: anywhere;
        --trial-gutter: clamp(1rem, 3vw, 1.65rem);
    }
    .site-trial-page .site-trial-heading {
        background: var(--dash-surface);
        border: 1px solid var(--dash-edge);
        border-radius: 1rem;
    }
    .site-trial-page .trial-title {
        padding: var(--trial-gutter);
        background: linear-gradient(125deg, transparent 77%, var(--dash-next) 77%);
        border-radius: 1rem 1rem 0 0;
    }
    .site-trial-page .trial-plan { margin: 0; color: var(--dash-muted); }
    .site-trial-page .trial-rate,
    .site-trial-page .site-trial-terms-summary {
        margin: 0;
        padding: .9rem var(--trial-gutter);
        background: transparent;
        border: none;
        border-top: 1px solid var(--dash-edge);
        border-radius: 0;
        font-variant-numeric: tabular-nums;
    }
    .site-trial-page .trial-rate strong { color: var(--dash-action); }
    .site-trial-page .site-trial-terms-summary {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr));
        gap: .65rem 1rem;
    }
    .site-trial-page .site-trial-terms-summary dd { margin: 0; font-weight: 650; }
    .site-trial-page .trial-actions,
    .site-trial-page .trial-sections {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .25rem 1.15rem;
    }
    .site-trial-page .trial-sections {
        padding: .2rem var(--trial-gutter);
        border-top: 1px solid var(--dash-edge);
    }
    .site-trial-page .trial-sections a { font-size: .925rem; font-weight: 650; }
    .site-trial-page [tabindex="-1"] { scroll-margin-block-start: 7rem; }
    .site-trial-page [tabindex="-1"]:focus {
        outline: 2px solid var(--dash-action);
        outline-offset: .25rem;
        border-radius: .125rem;
    }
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
    .site-trial-page .btn, .site-trial-page a {
        min-height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        max-inline-size: 100%;
        white-space: normal;
        text-align: center;
    }
    .site-trial-page > [role=status] { border-inline-start: 3px solid var(--dash-action); padding-inline-start: 1rem; }
    .site-trial-page .trial-events { list-style: none; padding: 0; }
    .site-trial-page .trial-events li {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: baseline;
        gap: .15rem 1rem;
        position: relative;
        padding: .65rem 0 .65rem 1.35rem;
    }
    .site-trial-page .trial-events li::before {
        content: "";
        position: absolute;
        inset: 0 auto 0 .35rem;
        border-inline-start: 1px solid var(--dash-edge);
    }
    .site-trial-page .trial-events li:first-child::before { inset-block-start: 1.4rem; }
    .site-trial-page .trial-events li:last-child::before { inset-block-end: calc(100% - 1.4rem); }
    .site-trial-page .trial-events li::after {
        content: "";
        position: absolute;
        inset: 1.1rem auto auto .05rem;
        inline-size: .65rem;
        block-size: .65rem;
        border: 2px solid var(--dash-action);
        border-radius: 50%;
        background: var(--dash-surface);
    }
    .site-trial-page .trial-events span { font-weight: 600; }
    .site-trial-page .trial-events time {
        color: var(--dash-muted);
        font-size: .9rem;
        font-variant-numeric: tabular-nums;
    }
    .site-trial-page .trial-events + nav { border-top: 1px solid var(--dash-edge); padding-top: .75rem; }
    @media (max-width: 480px) {
        /* Keep room for dates and confirmation text with enlarged type. */
        .site-product-panel #sitecritter-app-main > .site-trial-page {
            width: calc(100% - min(2.5rem, 12vw));
            --trial-gutter: min(1rem, 5vw);
        }
    }
    @container trial (max-width: 28rem) {
        .site-trial-page form .btn { width: 100%; }
        .site-trial-page .trial-stages p { grid-column: 1 / -1; }
        .site-trial-page .trial-stages li::before { grid-row: 1; }
        .site-trial-page .trial-stages h3 { align-self: center; }
    }
</style>
