<style>
.site-service-overview .delegation {
    container: delegation / inline-size;
    margin-top: 1.25rem;
    padding-top: 1.25rem;
    border-top: 1px solid var(--dash-edge);
    font-size: .93rem;
    line-height: 1.55;
    color: var(--dash-ink);
    overflow-wrap: anywhere;
}
.delegation [hidden], .delegation [role=status]:empty { display: none !important; }
.delegation #site-dns-nameservers {
    font-size: 1.08rem;
    font-weight: 700;
    scroll-margin-top: 5rem;
}
.delegation > p, .delegation details > p {
    color: var(--dash-muted);
    font-size: .9rem;
    margin: .45rem 0 .75rem;
    max-width: 67ch;
}
.delegation-expected, .delegation details {
    padding: .5rem .9rem;
    background: var(--dash-canvas);
    border: 1px solid var(--dash-edge);
    border-radius: .9rem;
    margin-bottom: .8rem;
}
.delegation-row, .delegation-actions, .delegation-expected li {
    display: flex;
    align-items: center;
    gap: .35rem .6rem;
    flex-wrap: wrap;
    justify-content: space-between;
}
.delegation h4 { font-size: .9rem; font-weight: 690; margin-block: .45rem; }
.delegation-expected ol { list-style: none; padding: 0; margin: 0; }
.delegation-expected li {
    border-top: 1px solid var(--dash-edge);
    padding-block: .35rem;
    flex-wrap: nowrap;
    counter-increment: server;
}
.delegation-expected li::before {
    content: counter(server, decimal-leading-zero);
    font: 650 .75rem ui-monospace, monospace;
    color: var(--dash-muted);
}
.delegation-expected li code {
    flex: 1;
    min-width: 0;
    color: var(--dash-ink);
    font: 600 .9rem/1.4 ui-monospace, monospace;
    user-select: all;
    overflow-wrap: anywhere;
}
.delegation :is(button, a) {
    display: inline-flex;
    gap: .45rem;
    align-items: center;
    justify-content: center;
    min-height: 44px;
    min-width: 44px;
    font-size: .875rem;
    font-weight: 650;
    line-height: 1.35;
    text-align: start;
    color: var(--dash-action);
}
.delegation button {
    padding: .4rem .65rem;
    border: 1px solid var(--dash-edge);
    border-radius: .65rem;
    background: var(--dash-surface);
}
.delegation button:hover { border-color: currentColor; }
.delegation button[data-copy-list] { background: transparent; border-color: transparent; }
.delegation button[data-copy-list]:hover { text-decoration: underline; }
.delegation button[data-compare] {
    scroll-margin-block-start: 5rem;
    background: var(--dash-action);
    color: var(--dash-on-action);
    border-color: transparent;
}
.delegation button[data-compare]:hover { background: var(--dash-action-hover); }
.delegation :is(button, a, textarea, summary, h3):focus-visible {
    outline: 3px solid var(--dash-action);
    outline-offset: 2px;
}
.delegation summary {
    min-height: 44px;
    padding-block: .65rem;
    font-weight: 650;
    color: var(--dash-action);
    cursor: pointer;
}
.delegation [data-copy-feedback] { margin: .5rem 0; font-weight: 650; }
.delegation label { font-size: .9rem; font-weight: 650; }
.delegation textarea {
    display: block;
    width: 100%;
    resize: vertical;
    margin-block: .45rem .7rem;
    font: 1rem/1.45 ui-monospace, monospace;
    padding: .65rem;
    color: var(--dash-ink);
    border: 1px solid var(--dash-muted);
    border-radius: .65rem;
    background: var(--dash-surface);
}
.delegation-actions { justify-content: start; margin-bottom: .35rem; }
.delegation-result[data-outcome] {
    margin-block: .85rem .35rem;
    padding: .85rem;
    border-radius: .65rem;
    font-size: .9rem;
    color: var(--dash-warning-ink);
    background: var(--dash-warning-paper);
}
.delegation-result[data-outcome=same] { color: var(--dash-info-ink); background: var(--dash-info-paper); }
.delegation-result p { font-weight: 630; margin: .55rem 0 .1rem; }
.delegation-result ul { padding-inline-start: 1.2rem; margin: 0; }
.delegation-result li { font-family: ui-monospace, monospace; }
@container delegation (max-width: 25rem) {
    .delegation-expected, .delegation details { padding-inline: .65rem; }
    .delegation-expected li::before, .delegation-expected button span { display: none; }
    .delegation-row { gap: 0 .6rem; }
    .delegation button[data-copy-list] { padding-inline: 0; }
}
@container delegation (max-width: 16rem) {
    .delegation-expected li code { font-size: .8rem; }
    .delegation-actions button { flex: 1 1 auto; }
}
</style>
