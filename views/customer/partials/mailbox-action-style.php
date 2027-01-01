<style>
.site-service-overview:has(#forwarders) .site-service-summary {
    container: mailbox-terms / inline-size;
    grid-template-columns: repeat(4, minmax(0, 1fr));
}
@container mailbox-terms (max-width: 42rem) {
    .site-service-summary > div { grid-column: span 2; }
}
@container mailbox-terms (max-width: 21rem) {
    .site-service-summary > div { grid-column: 1 / -1; }
}
/* WebKit includes unwrapped long domain options in the page width. */
:is(#business-email, #forwarders) select.form-select {
    white-space: normal;
    overflow-wrap: anywhere;
}
/* Keep room for the controls when text zoom would consume the phone gutters. */
@media (max-width: 575.98px) {
    .site-product-panel #sitecritter-app-main > .site-service-overview:has(#forwarders) {
        width: calc(100% - min(2.5rem, 6vw));
    }
    #forwarders > .card-body, #forwarders > .card-body > form.border.p-3 {
        padding-inline: .25rem !important;
    }
    :is(#business-email, #forwarders) select.form-select {
        background-position: right .35rem center;
        padding-inline: .35rem 1.25rem;
    }
}
.site-mailbox-action { align-self: start; border: 1px solid var(--dash-edge); border-radius: .6rem; min-width: 0; }
.site-mailbox-action > summary {
    display: flex;
    align-items: center;
    gap: .75rem;
    min-height: 48px;
    padding: .7rem .85rem;
    color: var(--dash-action);
    font-weight: 650;
    cursor: pointer;
    list-style: none;
    min-width: 0;
    overflow-wrap: anywhere;
}
.site-mailbox-action > summary::-webkit-details-marker { display: none; }
.site-mailbox-action > summary::after { content: '+'; margin-left: auto; flex: none; font-size: 1.25rem; line-height: 1; }
.site-mailbox-action[open] > summary { border-bottom: 1px solid var(--dash-edge); background: var(--dash-next); }
.site-mailbox-action[open] > summary::after { content: '−'; }
.site-mailbox-action > summary:hover { background: var(--dash-subtle); }
.site-mailbox-action > summary:focus-visible { outline: 3px solid var(--dash-action); outline-offset: 2px; }
.site-mailbox-action > form { padding: 1rem; }
/* Use the disclosure's available width (not the window width), including
   enlarged text beside the desktop navigation. */
.site-mailbox-tools { container: mailbox-actions / inline-size; }
@container mailbox-actions (max-width: 10rem) {
    .site-mailbox-action > summary { padding-inline: .2rem; gap: .1rem; flex-wrap: wrap; }
    .site-mailbox-action > form { padding-inline: .25rem; }
    .site-product-panel .site-mailbox .site-mailbox-action > form .btn { padding-inline: .25rem; }
    .site-mailbox-action > form .form-check { align-items: start; flex-direction: column; gap: .2rem; }
    .site-mailbox-action .form-check-label { max-inline-size: 100%; }
    .site-mailbox-tools > div > .border.p-3 { padding-inline: .25rem !important; }
}
</style>
