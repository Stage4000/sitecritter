<style>
    .publication-workspace {
        container: publish / inline-size;
        max-width: 1100px;
        overflow-wrap: anywhere;
        color: var(--builder-stage-ink);
        --release-space: clamp(.875rem, 2.5vw, 1.4rem);
    }
    .publication-workspace :is(button,input,textarea,a,select,summary) { min-height: 44px; max-width: 100%; }
    .publication-workspace :is(a,summary) { text-underline-offset: .2em; }
    .publication-workspace :focus-visible { outline: 3px solid var(--builder-stage-accent); outline-offset: 3px; }
    .publication-workspace :is(h2,textarea,.release-link-group) { scroll-margin-top: 1rem; }
    .publication-workspace code {
        min-width: 0;
        max-width: 100%;
        white-space: normal;
        overflow-wrap: anywhere;
        color: inherit;
    }
    .publication-workspace label { display: block; margin-block: .5rem; font-weight: 600; }
    .publication-workspace label:has(input[type=checkbox]) {
        display: flex !important;
        align-items: center;
        gap: .6rem;
        min-height: 44px;
        font-weight: 500;
    }
    .publication-workspace input[type=checkbox] {
        min-height: 20px;
        height: 20px;
        width: 20px;
        flex-shrink: 0;
        accent-color: var(--builder-stage-accent);
    }
    .publication-workspace button { margin-block: .25rem; }
    /* Use the existing compact website menu between the phone layout and the desktop rail. */
    @media (min-width: 768px) and (max-width: 79.999rem) {
        .site-product-panel .publication-workspace > .site-navigation {
            padding: 0;
            border: 0;
            margin-block: .75rem 1.25rem;
        }
        .site-product-panel .publication-workspace > .site-navigation .site-navigation-wide { display: none; }
        .site-product-panel .publication-workspace > .site-navigation .site-navigation-compact { display: block; min-width: 0; }
    }
    .publication-workspace .release-review-heading {
        display: grid;
        grid-template-columns: minmax(0, 1fr) min(24%, 11rem);
        gap: .6rem;
        align-items: center;
        margin-block: .5rem 1rem;
    }
    .release-review-heading img { width: 100%; height: auto; }
    .release-review-heading p { margin: 0; color: var(--dash-muted); }
    .release-back, .release-redirect-link, .release-retained a { display: inline-flex; gap: .4rem; align-items: center; font-weight: 600; }
    .release-back { font-size: .9rem; text-decoration: none; }
    .publication-workspace .site-builder-release-summary {
        padding: var(--release-space);
        background: var(--builder-stage-surface);
        border-inline-start: 1px solid var(--builder-stage-edge);
        padding-bottom: .6rem;
    }
    .release-overview {
        display: grid;
        grid-template-columns: minmax(0,1fr);
        gap: var(--release-space);
    }
    .release-decision {
        min-inline-size: 0;
        align-self: center;
    }
    @media (max-width: 767.98px) {
        .site-product-panel .publication-workspace { padding-top: .5rem !important; }
        .site-product-panel .publication-workspace > .site-navigation { margin-block: 0 .25rem; }
        .publication-workspace .site-navigation-compact summary { padding-block: .35rem; font-size: .875rem; }
        .publication-workspace .release-review-heading h1 { margin-bottom: .25rem; }
    }
    .publication-workspace .release-blog {
        display: flex; align-items: center; flex-wrap: wrap; gap: .75rem 1.5rem;
        padding: 1rem; border-radius: .85rem; background: var(--builder-stage-next); overflow-wrap: anywhere;
    }
    .release-blog > div { flex: 1 1 28rem; min-width: 0; }
    .publication-workspace .release-blog h2 { font-size: 1.05rem; margin: 0 0 .25rem; scroll-margin-top: 6rem; }
    .publication-workspace .release-blog p { max-width: 66ch; margin: 0; }
    .publication-workspace .release-blog a { display: inline-block; padding: .75rem; min-height: 44px; max-width: 100%; }
    .release-blog a span { font-weight: 400; }
    .publication-workspace .release-blog h2 { font-weight: 700; }
    .release-next, .release-steps, .release-impact {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: .45rem 1rem;
    }
    .publication-workspace .release-next h2 {
        display: flex;
        gap: .6rem;
        align-items: center;
        margin: 0;
        font-size: 1.2rem;
        letter-spacing: -.02em;
    }
    .release-next h2::before {
        content: "";
        width: .7rem;
        height: .7rem;
        flex: none;
        border-radius: 50%;
        background: var(--dash-success-ink);
        box-shadow: 0 0 0 .25rem var(--dash-success-paper);
        margin-inline: .25rem;
    }
    :is([data-needs-review=true],[data-paused]) .release-next h2::before {
        background: var(--dash-warning-ink);
        box-shadow: 0 0 0 .25rem var(--dash-warning-paper);
    }
    .release-next h2.release-selected::before { content: none; }
    .release-selected svg {
        flex: none;
        border-radius: 50%;
        color: var(--dash-success-ink);
        background: var(--dash-success-paper);
    }
    .publication-workspace .site-builder-release-summary .release-next a {
        padding: .5rem 1rem;
        border-radius: .65rem;
        background: var(--dash-action);
        color: var(--dash-on-action);
        font-weight: 650;
        text-decoration: none;
        justify-content: center;
    }
    .publication-workspace :is(.release-next a,.release-back,.release-page-actions a):hover { text-decoration: underline; }
    .publication-workspace .release-counts {
        display: flex;
        flex-wrap: wrap;
        gap: .25rem 1.2rem;
        margin: .5rem 0 .85rem;
        padding: 0;
        font-size: .9rem;
        list-style: none;
    }
    .release-counts strong { font-variant-numeric: tabular-nums; color: var(--builder-stage-accent); }
    .publication-workspace .release-counts .release-changes span { display: inline; min-height: 0; font-weight: 600; }
    .publication-workspace .release-photos h2 { scroll-margin-block-start: 6rem; }
    .publication-workspace .release-photos p { margin: .4rem 0; max-width: 76ch; }
    .release-photo-grid {
        display: grid; gap: .8rem; margin-block: 1rem;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr));
    }
    .release-photo {
        background: var(--builder-stage-next); padding: .9rem;
        border-radius: .85rem; font-variant-numeric: tabular-nums;
    }
    .publication-workspace .release-photo h3 { margin: 0; font-size: 1.05rem; font-weight: 700; }
    .release-photo > span { display: block; margin-bottom: .65rem; font-size: .875rem; }
    .release-photo a {
        display: grid; gap: .15rem; margin-block-start: .4rem; padding: .55rem .75rem; border-radius: .65rem;
        background: var(--builder-stage-surface); color: var(--builder-stage-accent); text-decoration: none;
    }
    .release-photo a strong { text-decoration: underline; }
    .release-photo a span { font-size: .875rem; color: var(--builder-stage-ink); }
    .release-photo a:hover { box-shadow: inset 0 0 0 2px currentColor; }
    .release-photo summary { padding-block: .7rem; cursor: pointer; font-weight: 600; }
    .release-photo-return { display: flex; flex-wrap: wrap; gap: .4rem 1rem; align-items: center; justify-content: space-between; }
    @container publish (max-width: 22rem) {
        .release-photo { padding: .65rem .4rem; }
        .release-photo a { padding-inline: .3rem; }
    }
    .publication-workspace .release-address-help h2 { scroll-margin-block-start: 6rem; }
    .publication-workspace .release-address-help p { margin: .5rem 0; max-width: 68ch; }
    .release-address-help details { margin-top: 1rem; background: var(--builder-stage-next); border-radius: .8rem; padding: .15rem .8rem; }
    .release-address-help details[open] { padding-bottom: .9rem; }
    .release-address-help summary { padding-block: .7rem; font-weight: 650; cursor: pointer; }
    .release-address-help label { margin-bottom: .35rem; }
    .release-address-help textarea { resize: vertical; max-width: 100%; }
    .release-address-help [role=status] { display: inline-block; margin: .5rem .25rem 0; }
    .publication-workspace #builder-review-result { scroll-margin-block-start: 6rem; }
    .release-address-help textarea { field-sizing: content; min-height: 5rem; max-height: 24rem; }
    @container publish (max-width: 22rem) {
        .publication-workspace :is(.release-address-help,.release-photos) { padding-inline: .35rem; }
        .release-address-help details { background: none; padding-inline: 0; }
        .release-address-help textarea, .release-address-help .btn, .release-photos .btn { padding-inline: .3rem; }
    }
    .release-size { font-size: .9rem; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
    .release-size summary { cursor: pointer; font-weight: 650; color: var(--builder-stage-accent); padding-block: .65rem; }
    .release-size meter { display: block; width: 100%; height: 1rem; margin-bottom: .5rem; }
    .release-size dl { display: grid; gap: .5rem; padding: .85rem; border: 1px solid var(--builder-stage-edge); border-radius: .8rem; }
    .release-size dl > div { display: flex; flex-wrap: wrap; gap: .25rem 1rem; justify-content: space-between; align-items: baseline; }
    .publication-workspace .release-size :is(dt,dd) { margin: 0; }
    @media (max-width: 30rem) {
        .release-size dl { padding-inline: 0; border-inline: 0; border-radius: 0; }
    }
    .release-review-status {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .45rem 1rem;
        margin: .75rem 0 .4rem;
        padding-top: .75rem;
        border-top: 1px solid var(--builder-stage-edge);
        font-size: .95rem;
    }
    .publication-workspace .release-review-status dt { margin-top: 0; font-size: .8rem; color: var(--dash-muted); }
    .release-review-status > div:only-child {
        grid-column: 1 / -1;
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: .25rem .65rem;
    }
    .release-review-status dd { margin: .125rem 0 0; font-weight: 600; }
    .publication-workspace .release-review-status dd span { display: inline; min-height: 0; }
    .release-scope { font-size: .875rem; color: var(--dash-muted); margin: 0 0 .5rem; }
    .publication-workspace .release-steps {
        border-block-start: 1px solid var(--builder-stage-edge);
        margin-top: 1rem;
        padding-top: .6rem;
        font-size: .875rem;
        gap: .125rem .8rem;
    }
    .publication-workspace .release-steps > a { font-weight: 550; color: var(--dash-muted); }
    .publication-workspace .release-edit-state:empty { display: none; }
    .publication-workspace .release-pause, .publication-workspace .release-edit-state {
        background: var(--dash-warning-paper);
        color: var(--dash-warning-ink);
        border-radius: .7rem;
        padding: .7rem 1rem;
        font-size: .93rem;
        margin-block: .75rem;
    }
    .release-pause:not([hidden]) {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .125rem 1rem;
        flex-wrap: wrap;
    }
    .publication-workspace .release-pause a {
        display: inline-flex;
        align-items: center;
        color: inherit;
        font-weight: 650;
    }
    .publication-workspace .release-steps ol { counter-reset: stage; padding: 0; list-style: none; gap: .125rem 1rem; }
    .publication-workspace .release-steps li { padding: 0; counter-increment: stage; }
    .release-steps [data-preview-pages] { background: var(--builder-stage-surface); }
    .release-steps li > :is(a,span)::before {
        content: counter(stage);
        display: grid;
        place-items: center;
        inline-size: 1.5rem;
        block-size: 1.5rem;
        flex: none;
        border-radius: 50%;
        color: var(--builder-stage-accent);
        background: var(--builder-stage-next);
        font-size: .8rem;
        font-weight: 700;
        margin-right: .45rem;
    }
    .publication-workspace .site-builder-release-summary .release-steps a { text-decoration: none; font-weight: 600; }
    .publication-workspace .site-builder-release-summary .release-steps a:hover { text-decoration: underline; }
    .release-pages { margin-block: 1.5rem; }
    .release-pages h2 { font-weight: 700; font-size: 1.2rem; margin-bottom: .3rem; }
    .release-pages > p { margin: 0 0 .75rem; font-size: .9rem; color: var(--dash-muted); }
    .release-review-pages, .release-address-list {
        list-style: none;
        padding: 0;
        margin: 0;
        border: 1px solid var(--builder-stage-edge);
        border-radius: .9rem;
        background: var(--builder-stage-surface);
    }
    .release-review-pages li {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .5rem 1rem;
        padding: 1rem var(--release-space);
    }
    .release-review-pages li + li, .release-address-list li + li { border-top: 1px solid var(--builder-stage-edge); }
    @supports not selector(:has(*)) {
        .publication-workspace label.release-filter { display: none; }
    }
    .release-pages:has(.release-filter input:checked) .release-review-pages li:not([data-page-change]) { display: none; }
    .release-page-copy { min-width: 0; flex: 1 1 17rem; }
    .release-page-copy > div { display: flex; flex-wrap: wrap; gap: .35rem .75rem; align-items: center; }
    .release-page-copy p { margin: .25rem 0 0; color: var(--dash-muted); font-size: .875rem; }
    .release-page-links, .release-inventory a, .release-checks a {
        display: inline-flex;
        align-items: center;
        font-size: .9rem;
        font-weight: 600;
    }
    .release-page-issues summary { cursor: pointer; padding-block: .65rem; font-size: .9rem; font-weight: 600; }
    .release-page-issues a { display: flex; flex-wrap: wrap; gap: .25rem; }
    .release-inventory { display: flex; flex-wrap: wrap; align-items: center; gap: .2rem 1.2rem; margin-bottom: .5rem; }
    .release-inventory small { color: var(--dash-muted); font-size: .875rem; }
    .release-approval {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .35rem 1rem;
        flex-wrap: wrap;
        padding-top: .65rem;
        border-top: 1px solid var(--builder-stage-edge);
    }
    .release-approval label:has(input:enabled) { cursor: pointer; }
    .publication-workspace .release-checks .release-check-clear {
        display: flex;
        max-inline-size: 76ch;
        align-items: center;
        gap: .55rem;
        margin-bottom: .5rem;
        font-weight: 600;
        color: var(--dash-success-ink);
    }
    .release-check-clear svg { flex: none; }
    .release-page-diff {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .45rem .95rem;
        margin: .65rem 0 0;
    }
    .release-page-diff div { min-width: 0; }
    .release-page-diff dt, .release-page-diff small, .release-link-sources small {
        display: block;
        font-size: .815rem;
        color: var(--dash-muted);
    }
    .release-page-diff dd { margin: .15rem 0 0; font-size: .94rem; }
    .release-page-diff div:first-child code { color: var(--builder-stage-ink); }
    .release-page-diff code { font-size: .95rem; font-weight: 600; }
    .release-page-tag {
        padding: .2rem .575rem;
        border: 1px solid var(--builder-stage-edge);
        border-radius: 2rem;
        color: var(--dash-muted);
        font-size: .8rem;
        font-weight: 600;
    }
    :is([data-page-change],[data-output-change]) .release-page-tag { background: var(--builder-stage-next); border-color: transparent; color: var(--builder-stage-accent); }
    .release-page-copy > .release-starter-review {
        display: block;
        margin-top: .75rem;
        padding: .9rem min(1rem, 4%) .25rem;
        border-inline-start: 3px solid var(--builder-stage-ink);
        border-radius: .35rem;
        background: var(--builder-stage-next);
        font-size: .925rem;
        overflow-wrap: anywhere;
    }
    .release-page-copy .release-starter-review p { margin: .25rem 0; }
    .release-starter-review a {
        display: inline-block;
        max-width: 100%;
        padding-block: .6rem;
        min-height: 44px;
        font-weight: 650;
        color: var(--builder-stage-ink);
        text-underline-offset: .2em;
    }
    .release-page-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
    .release-page-actions a {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .4rem;
        padding: .5rem .875rem;
        font-weight: 600;
        font-size: .9rem;
        text-decoration: none;
        border-radius: .65rem;
        border: 1px solid var(--builder-stage-edge);
    }
    .release-page-actions .release-preview { background: var(--builder-stage-next); border-color: transparent; }
    .release-impact, .release-retained { background: var(--builder-stage-next); border-radius: .65rem; padding: .65rem .875rem; }
    .release-impact { font-size: .9rem; padding-block: .35rem; }
    .release-impact.needs-review { color: var(--dash-warning-ink); background: var(--dash-warning-paper); }
    .site-product-panel .publication-workspace .release-impact a {
        display: inline-flex;
        align-items: center;
        color: inherit;
        font-weight: 600;
    }
    .release-address-list li {
        display: grid;
        align-items: baseline;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .25rem 1rem;
        padding: .75rem 1rem;
    }
    .release-address-list small { display: block; color: var(--dash-muted); }
    .release-address-list strong { display: block; color: var(--dash-warning-ink); }
    .release-address-list button { white-space: normal; overflow-wrap: anywhere; font-size: .9rem; }
    .release-addresses .release-review-advanced { padding: 0; border: 0; margin: 1rem 0 0; }
    .publication-workspace .release-check-heading, .release-link-sources li {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: .35rem .85rem;
    }
    .publication-workspace .release-check-heading { margin-bottom: .65rem; }
    .publication-workspace .release-check-heading h2 { margin: 0; font-size: 1.2rem; }
    .publication-workspace .release-checks button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .45rem;
        font-size: .9rem;
        white-space: normal;
        font-weight: 600;
        overflow-wrap: anywhere;
    }
    .release-check-heading button svg { flex: none; }
    .publication-workspace .release-check-heading :is(p,button) { margin: 0; }
    .publication-workspace .release-checks p { margin: .35rem 0; font-size: .92rem; max-inline-size: 76ch; }
    .publication-workspace .release-checks :is(.release-check-heading p,.release-check-guide,.release-check-scope) {
        font-size: .86rem;
        color: var(--dash-muted);
    }
    .publication-workspace .release-checks :is(.release-check-error,.release-check-advice) {
        padding: .6rem .8rem;
        max-inline-size: none;
        border-radius: .6rem;
        font-weight: 500;
        background: var(--dash-warning-paper);
        color: var(--dash-warning-ink);
    }
    .publication-workspace .release-checks .release-check-advice {
        background: var(--dash-success-paper);
        color: var(--dash-success-ink);
    }
    .release-check-list, .release-link-sources { padding: 0; list-style: none; margin: 0; }
    .release-check-list { display: grid; gap: .9rem; margin: .8rem 0; }
    .release-link-group {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        align-items: stretch;
        border: 1px solid var(--builder-stage-edge);
        border-radius: .8rem;
        overflow-wrap: anywhere;
    }
    .release-link-group:target { border-color: var(--builder-stage-accent); }
    .release-link-route {
        padding: .9rem 1rem;
        background: var(--dash-canvas);
        border-radius: .8rem .8rem 0 0;
    }
    .release-link-route h3 {
        display: flex;
        flex-wrap: wrap;
        gap: .25rem .65rem;
        align-items: center;
        font-weight: 650;
        font-size: 1.08rem;
        margin: 0;
    }
    .release-link-route h3 code { font-size: 1rem; }
    .site-product-panel .publication-workspace .release-link-route h3 code:first-child { color: var(--builder-stage-ink); }
    .release-link-route svg { color: var(--dash-muted); }
    .release-link-route .release-optional { color: var(--dash-success-ink); font-weight: 600; }
    .release-link-sources { align-self: center; padding-inline: 1rem; }
    .release-link-sources li { padding-block: .75rem; gap: .15rem .65rem; }
    .release-link-sources li > div { flex: 1 1 9rem; min-width: 0; }
    .release-link-sources a { gap: .35rem; padding-inline: .7rem; border: 1px solid var(--builder-stage-edge); border-radius: .65rem; }
    .release-link-sources a:hover { background: var(--builder-stage-next); }
    .site-product-panel .publication-workspace .release-link-sources small code { font-size: inherit; color: inherit; }
    .release-link-sources small { margin-top: .2rem; }
    .release-link-sources li + li { border-block-start: 1px solid var(--builder-stage-edge); }
    .release-link-sources bdi { font-weight: 630; }
    @container publish (min-width: 44rem) {
        .release-link-group { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); }
        .release-link-route { border-radius: .8rem 0 0 .8rem; }
    }
    .publication-workspace .site-builder-release-stage > :last-child { margin-bottom: 0; }
    .release-review-advanced {
        margin-block: .75rem;
        padding: .5rem var(--release-space);
        border: 1px solid var(--builder-stage-edge);
        border-radius: .875rem;
        background: var(--builder-stage-surface);
    }
    .release-review-advanced summary { padding-block: .65rem; font-weight: 650; cursor: pointer; }
    .release-review-advanced h3 { font-size: 1.05rem; font-weight: 650; }
    .publication-workspace .release-review-advanced form { padding: 1rem 0 0; border: 0; border-top: 1px solid var(--builder-stage-edge); border-radius: 0; }
    .release-review-advanced :is(textarea,pre) { font-family: var(--bs-font-monospace); }
    .release-review-advanced pre { white-space: pre-wrap; max-height: 12rem; overflow: auto; }
    .release-review-advanced legend { font-size: 1rem; font-weight: 600; }
    .redirect-restore {
        margin-top: 1.25rem;
        border-top: 1px solid var(--builder-stage-edge);
        scroll-margin-top: 1rem;
    }
    .redirect-restore > summary { color: var(--builder-stage-accent); }
    .restore-compare {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr));
        gap: .8rem;
        margin-block: 1rem;
    }
    .restore-settings {
        background: var(--builder-stage-surface);
        border: 1px solid var(--builder-stage-edge);
        border-radius: .8rem;
        padding: 1rem;
        min-width: 0;
    }
    .redirect-restore > summary { scroll-margin-top: 1rem; }
    .restore-settings:last-child { background: var(--builder-stage-next); }
    .restore-settings:last-child h3 { color: var(--builder-stage-accent); }
    .restore-settings h4 { font-size: .86rem; font-weight: 650; margin: .9rem 0 .25rem; }
    .restore-settings ul { margin: 0; padding-left: 1.15rem; font-size: .9rem; }
    .restore-settings code { display: inline; margin-inline-start: .25rem; }
    .restore-settings pre {
        font-size: .85rem;
        max-width: 100%;
        padding: .6rem;
        color: inherit;
        background: var(--builder-stage-surface);
        border: 1px solid var(--builder-stage-edge);
        border-radius: .45rem;
        overflow-wrap: anywhere;
        margin: 0;
    }
    .redirect-restore .restore-confirmation {
        display: flex;
        align-items: center;
        gap: .7rem;
        min-height: 44px;
        margin: .5rem 0;
        cursor: pointer;
    }
    .restore-confirmation input { flex-shrink: 0; margin: 0; }
    .restore-confirmation input[aria-invalid="true"]:not(:checked) { outline: 2px solid var(--builder-stage-accent); outline-offset: 2px; }
    @container publish (max-width: 35rem) {
        .redirect-restore button { width: 100%; white-space: normal; }
        .restore-settings { padding: .75rem; }
    }
    .release-review-advanced p { margin-block: .45rem; font-size: .9rem; color: var(--dash-muted); }
    @container publish (max-width: 37rem) {
        .publication-workspace .release-review-heading { margin-block: 0 .75rem; }
        .release-review-heading img { align-self: start; margin-top: .5rem; }
        .release-review-heading p { font-size: .9rem; }
        .release-next a, .release-page-actions { width: 100%; }
        .release-page-actions a { flex: 1 1 auto; }
        .release-review-status, .release-address-list li { grid-template-columns: minmax(0, 1fr); }
        .release-impact { padding-top: .75rem; gap: 0; }
        .release-steps ol { width: 100%; }
        .publication-workspace .release-approval button { width: 100%; }
        .publication-workspace .release-checks button { width: 100%; }
        .release-link-route, .release-link-sources { padding-inline: .8rem; }
        .release-inventory { gap: 0 .8rem; }
    }
    @container publish (max-width: 19rem) {
        .publication-workspace .release-review-heading { grid-template-columns: 1fr; }
        .release-review-heading img { display: none; }
        .release-review-heading h1 { line-height: 1.15; }
        .publication-workspace .release-review-pages li { --release-space: 10px; }
        .publication-workspace .release-tile:not([hidden]) ~ :is(.release-page-copy, .release-page-actions) {
            padding-inline: 10px;
        }
        .release-page-diff { grid-template-columns: minmax(0,1fr); }
    }
    .release-pages-heading { display: flex; gap: .75rem; align-items: center; justify-content: space-between; margin: 0 0 1rem; flex-wrap: wrap; }
    .release-pages-heading p { margin: 0; }
    .release-pages-heading [data-preview-candidate]:not([hidden]) {
        display: inline-flex; align-items: center; gap: .45rem; min-height: 44px; padding: .55rem .95rem;
        border: 1px solid var(--builder-stage-accent); border-radius: .65rem; color: var(--builder-stage-accent);
        font-size: .9rem; background: var(--builder-stage-surface); font-weight: 650;
    }
    .release-pages-heading [data-preview-candidate]:hover { text-decoration: underline; text-underline-offset: .2em; }
    .release-counts a { color: var(--builder-stage-accent); font-weight: 650; }
    .release-output {
        display: grid;
        grid-template-columns: 5rem minmax(0,1fr) auto;
        align-items: center;
        gap: 1rem;
        padding: 1rem var(--release-space);
        margin-block-end: 1.2rem;
        border: 1px solid var(--builder-stage-edge);
        border-radius: 1rem;
        background: linear-gradient(108deg,var(--builder-stage-next),var(--builder-stage-surface) 85%);
    }
    .release-map { width: 100%; height: auto; color: var(--builder-stage-accent); }
    .release-output h3 { margin: 0; font-size: 1.04rem; line-height: 1.3; font-weight: 700; scroll-margin-top: 1rem; }
    .release-output p { margin: .35rem 0 0; color: var(--dash-muted); font-size: .9rem; }
    .release-output ul {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
        list-style: none;
        margin: .65rem 0 0;
        padding: 0;
    }
    .release-output li {
        display: inline-flex;
        align-items: center;
        gap: .45rem;
        padding: .2rem .45rem .2rem .6rem;
        border-radius: .55rem;
        font-size: .82rem;
        font-weight: 600;
        background: var(--builder-stage-surface);
        border: 1px solid var(--builder-stage-edge);
    }
    .release-output li > span {
        padding: .05rem .35rem;
        min-width: 1.45rem;
        text-align: center;
        font-variant-numeric: tabular-nums;
        color: var(--builder-stage-accent);
        background: var(--builder-stage-next);
        border-radius: .4rem;
    }
    .release-output button:not([hidden]) {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        gap: .5rem;
        padding: .6rem .9rem;
        border: 1px solid transparent;
        border-radius: .65rem;
        background: var(--builder-stage-accent);
        color: var(--builder-stage-surface);
        font-weight: 660;
        font-size: .9rem;
    }
    .release-output button:hover { text-decoration: underline; text-underline-offset: .2em; }
    .release-page-copy .release-area-list { color: var(--builder-stage-accent); font-weight: 620; }
    .release-area-list button:not([hidden]) + span { display: none; }
    .release-area-list button:not([hidden]) {
        display: inline-flex;
        gap: .4rem;
        align-items: center;
        padding: 0;
        border: 0;
        background: transparent;
        text-align: start;
        color: inherit;
        font: inherit;
    }
    .release-area-list button svg { flex: none; }
    .release-area-list button:hover { text-decoration: underline; text-underline-offset: .2em; }
    @container publish (max-width: 48em) {
        .release-output { grid-template-columns: 4rem minmax(0,1fr); gap: .8rem; }
        .release-output button { grid-column: 2; justify-self: start; }
    }
    @container publish (max-width: 30em) {
        .release-output { display: flex; flex-direction: column; align-items: stretch; }
        .release-map { display: none; }
    }
    .release-link-issues { display: grid; list-style: none; padding: 0; gap: .85rem; }
    .release-link-issues li {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .75rem 1.2rem;
        padding: 1rem;
        border: 1px solid var(--builder-stage-edge);
        border-radius: .8rem;
        background: var(--builder-stage-surface);
    }
    .release-link-issues li > div { flex: 1 1 22rem; min-width: 0; overflow-wrap: anywhere; }
    .release-link-issues li p { margin: 0; font-size: .9rem; }
    .release-link-issues .release-link-source { color: var(--dash-muted); font-size: .8rem; }
    .release-link-source bdi { margin-inline-start: .4rem; }
    .release-link-issues .release-link-target {
        display: flex;
        align-items: center;
        gap: .25rem .55rem;
        flex-wrap: wrap;
        margin-block: .25rem;
        font-size: 1rem;
    }
    .release-link-target :is(code,strong) { min-width: 0; color: inherit; overflow-wrap: anywhere; }
    .release-link-target svg { flex-shrink: 0; color: var(--dash-muted); }
    .publication-workspace .release-link-issues a {
        display: inline-flex;
        gap: .5rem;
        align-items: center;
        min-height: 44px;
        padding: .5rem 1rem;
        border: 1px solid currentColor;
        border-radius: .65rem;
        text-decoration: none;
        font-weight: 620;
    }
    .publication-workspace .release-link-issues a:hover { text-decoration: underline; text-underline-offset: .2em; }
</style>
