<?php
// Reuse only the public monthly website offers supplied to account entry.
// Extra choices stay inert and never create account links or form controls.
?>
<template data-other-offers>
    <?php foreach (array_slice($alternatives, $inlineLimit) as $offer) $offerDetails($offer); ?>
</template>
<dialog class="signup-compare" aria-labelledby="signup-compare-heading" aria-describedby="signup-compare-info">
    <header>
        <div>
            <p><svg width="18" height="18" aria-hidden="true" fill="none" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.6">
                    <rect x="2" y="3" width="16" height="14" rx="2"/><path d="M2 7h16M8 7v10"/>
                </svg> Website hosting</p>
            <h2 id="signup-compare-heading">Compare plans</h2>
        </div>
        <button type="button" data-plan-close autofocus aria-label="Close comparison">
            <svg width="20" height="20" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.8" fill="none" aria-hidden="true">
                <path d="m4 4 12 12M16 4 4 16"/>
            </svg>
        </button>
    </header>
    <div class="signup-pair">
        <?php foreach (['First plan', 'Second plan'] as $caption): ?>
            <section class="signup-column" aria-label="<?= e($caption) ?>">
                <div class="signup-rate">
                    <small data-choice-label><?= e($caption) ?></small>
                    <select aria-label="<?= e($caption) ?>" hidden></select>
                    <span data-product></span>
                    <h3></h3>
                    <p><strong data-price></strong> <span>USD / month</span></p>
                </div>
                <div class="signup-capacity">
                    <strong data-capacity></strong>
                    <span class="signup-meter" aria-hidden="true"><i></i></span>
                </div>
                <div class="signup-builder">
                    <strong>Page Builder</strong>
                    <span data-builder-detail></span>
                </div>
                <button type="button" data-pick-plan>Use this plan</button>
            </section>
        <?php endforeach; ?>
    </div>
    <div class="signup-differences" role="status" aria-atomic="true"></div>
    <footer>
        <p id="signup-compare-info">Domain registration and business email are separate. You’ll confirm the current price before ordering. Choosing here won’t place an order.</p>
        <button data-plan-back type="button">Go back</button>
    </footer>
</dialog>
<style>
    .signup-plan-actions:has([data-plan-compare]:not([hidden])) {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: start;
        margin-block: .7rem -.35rem;
        border-top: 1px solid var(--auth-edge);
    }
    .signup-plan-actions:has([data-plan-compare]:not([hidden])) details {
        grid-area: 1/1/2/3;
        margin: 0;
        min-width: 0;
        border: none;
    }
    .signup-plan-actions:has([data-plan-compare]:not([hidden])) summary { width: 48%; }
    [data-plan-compare]:not([hidden]) {
        grid-area: 1/2;
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: .45rem;
        font-size: .84rem;
        font-weight: 650;
        border: 0;
        background: transparent;
        color: var(--auth-accent);
        padding: .5rem 0;
        min-height: 44px;
    }
    [data-plan-compare]:hover { text-decoration: underline; text-underline-offset: .22rem; }
    html:has(.signup-compare[open]) { overflow: hidden; }
    .signup-compare {
        width: min(44rem, 100vw - 1.5rem);
        max-width: none;
        max-height: calc(100dvh - 1.5rem);
        border: 1px solid var(--auth-edge);
        border-radius: 1.35rem;
        margin: auto;
        padding: clamp(14px, 3vw, 26px);
        background: var(--auth-surface);
        color: var(--auth-ink);
        font-size: .94rem;
        line-height: 1.45;
        overflow: auto;
        overscroll-behavior: contain;
        box-shadow: 0 20px 70px rgb(0 0 0 / 18%);
        container: plan-pair / inline-size;
    }
    .signup-compare::backdrop { background: rgb(24 18 25 / 58%); }
    .signup-compare :is(h2,h3,p) { margin: 0; color: inherit; line-height: inherit; }
    .signup-compare :is(header,footer) { display: flex; gap: 1rem; align-items: center; justify-content: space-between; }
    .signup-compare header p { display: flex; align-items: center; gap: .4rem; font-size: .78rem; color: var(--auth-accent); font-weight: 700; }
    .site-auth-plan .signup-compare header h2 { color: var(--auth-ink); font-size: 1.55rem; font-weight: 730; letter-spacing: -.025em; }
    .signup-compare button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: var(--auth-surface);
        color: var(--auth-ink);
        border: 1px solid var(--auth-control-edge);
        border-radius: .75rem;
        padding: .6rem .85rem;
        font-weight: 650;
        font-size: .9rem;
        min-width: 44px;
        min-height: 44px;
    }
    .signup-compare [data-plan-close] { padding: 0; border-color: var(--auth-edge); }
    .signup-compare select {
        font: inherit;
        font-size: 1rem;
        color: var(--auth-ink);
        background: var(--auth-surface);
        border: 1px solid var(--auth-control-edge);
        border-radius: .65rem;
        min-height: 44px;
        width: 100%;
        padding-inline: .4rem;
        margin-bottom: .45rem;
    }
    .signup-compare :is(button,select):focus-visible, [data-plan-compare]:focus-visible {
        outline: 3px solid var(--auth-accent);
        outline-offset: 3px;
    }
    .signup-compare button:enabled:hover { background: var(--auth-wash); color: var(--auth-accent); border-color: currentColor; }
    .signup-pair {
        display: grid;
        grid-template-columns: repeat(2,minmax(0,1fr));
        gap: .8rem;
        margin-block: 1rem .8rem;
    }
    .signup-column {
        display: grid;
        grid-template-rows: subgrid;
        grid-row: span 4;
        gap: 0;
        min-width: 0;
        border: 1px solid var(--auth-edge);
        padding: 1rem;
        border-radius: .95rem;
        background: var(--auth-page);
    }
    .signup-column[data-selected] { background: var(--auth-surface); border-color: var(--auth-accent); }
    .signup-column [data-choice-label] {
        display: block;
        margin-bottom: .65rem;
        font-size: .75rem;
        font-weight: 700;
        color: var(--auth-muted);
    }
    .signup-column[data-selected] [data-choice-label] { color: var(--auth-accent); }
    .signup-column[data-selected] [data-choice-label]::before { content: "✓"; margin-inline-end: .35rem; }
    .signup-rate { min-width: 0; padding-bottom: .8rem; }
    .signup-rate h3 { font-size: 1.07rem; font-weight: 700; }
    .signup-rate p { display: flex; align-items: baseline; flex-wrap: wrap; gap: .1rem .35rem; margin-top: .45rem; }
    .signup-rate strong { color: var(--auth-ink); font-size: 1.55rem; letter-spacing: -.03em; font-variant-numeric: tabular-nums; }
    .signup-rate span, .signup-builder span { color: var(--auth-muted); font-size: .8rem; }
    .signup-column :is(.signup-capacity, .signup-builder) {
        display: grid;
        align-content: center;
        gap: .3rem;
        padding-block: .75rem;
        border-top: 1px solid var(--auth-edge);
        font-size: .88rem;
    }
    .signup-meter:not([hidden]) {
        display: block;
        height: .4rem;
        background: var(--auth-edge);
        border-radius: 1rem;
        overflow: hidden;
    }
    .signup-meter i { display: block; height: 100%; background: var(--auth-accent); border-radius: inherit; }
    .signup-column [data-pick-plan]:enabled { background: var(--auth-accent); color: var(--auth-on-accent); border-color: transparent; }
    .signup-column [data-pick-plan]:enabled:hover { background: var(--auth-accent-hover); }
    .signup-column [data-pick-plan]:disabled { color: var(--auth-muted); border-color: var(--auth-edge); }
    .signup-differences {
        padding: .75rem 1rem;
        border-radius: .75rem;
        background: var(--auth-wash);
        color: var(--auth-ink);
        font-size: .875rem;
        font-weight: 590;
    }
    .signup-differences strong { display: block; margin-bottom: .2rem; }
    .signup-differences span { font-weight: 450; }
    .signup-compare footer { margin-top: 1rem; }
    .signup-compare footer p { font-size: .82rem; color: var(--auth-muted); }
    .signup-compare footer button { flex: none; }
    @container entry (width < 24rem) {
        .signup-plan-actions [data-plan-compare] svg { display: none; }
    }
    @container entry (width < 20rem) {
        .site-auth-entry .site-auth-steps:has(~ .site-auth-plan [data-plan-compare]:not([hidden])) {
            margin-block-end: .5rem;
        }
        .site-auth.site-auth-entry .site-auth-plan:has([data-plan-compare]:not([hidden])) {
            margin-bottom: .5rem;
            padding: .5rem .625rem;
        }
        .site-auth-entry .site-auth-plan .plan-offer { gap: .1rem; }
        .signup-plan-actions:has([data-plan-compare]:not([hidden])) { margin-block: .35rem -.4rem; }
        .signup-plan-actions:has([data-plan-compare]:not([hidden])) summary { width: 58%; }
        .signup-plan-actions [data-plan-compare] span span { display: none; }
    }
    @container entry (width < 15rem) {
        .signup-plan-actions:has([data-plan-compare]:not([hidden])) { display: block; }
        .signup-plan-actions:has([data-plan-compare]:not([hidden])) summary { width: 100%; }
    }
    @container plan-pair (width < 32rem) {
        .signup-pair { gap: .45rem; }
        .signup-column { padding: .65rem; }
        .signup-rate strong { font-size: 1.25rem; }
        .signup-compare .signup-column button { font-size: .83rem; padding-inline: .35rem; }
        .signup-compare footer { flex-wrap: wrap; gap: .65rem; }
    }
    @container plan-pair (width < 17rem) {
        .signup-pair { grid-template-columns: minmax(0,1fr); }
        .signup-column { grid-template-rows: auto; grid-row: auto; }
        .signup-compare header { flex-wrap: wrap; }
    }
    @media (forced-colors: active) {
        .signup-meter { border: 1px solid CanvasText; }
        .signup-column[data-selected] { outline: 2px solid Highlight; }
    }
</style>
