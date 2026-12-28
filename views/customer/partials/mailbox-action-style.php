<style>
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
    .site-mailbox-action > summary { padding-inline: .2rem; gap: .1rem; }
    .site-mailbox-action > form { padding-inline: .25rem; }
    .site-product-panel .site-mailbox .site-mailbox-action > form .btn { padding-inline: .25rem; }
    .site-mailbox-action > form .form-check { align-items: start; flex-direction: column; gap: .2rem; }
    .site-mailbox-action .form-check-label { max-inline-size: 100%; }
    .site-mailbox-tools > div > .border.p-3 { padding-inline: .25rem !important; }
}
</style>
