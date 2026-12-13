<style>
.site-exception-queue .exception-overview {
    border: 1px solid var(--bs-border-color);
    border-left: .3rem solid var(--bs-danger);
}
.site-exception-queue .exception-count {
    display: grid;
    place-items: center;
    flex: 0 0 3.75rem;
    min-height: 3.75rem;
    border-radius: .9rem;
    color: var(--bs-body-color);
    font-size: 1.65rem;
    font-weight: 700;
    line-height: 1;
}
.site-exception-queue .exception-kicker {
    font-weight: 700;
    color: var(--bs-emphasis-color);
}
.site-exception-queue .exception-status {
    color: var(--bs-body-color);
    font-size: .875rem;
    font-weight: 600;
}
.site-exception-queue .exception-record {
    background: var(--bs-body-bg);
    border-left: .25rem solid var(--bs-warning) !important;
}
.site-exception-queue .table-responsive:focus-visible,
.site-exception-queue a:focus-visible {
    outline: 3px solid var(--bs-primary);
    outline-offset: 2px;
}
@media (max-width: 575.98px) {
    .site-exception-queue .site-module-header { align-items: stretch; }
    .site-exception-queue .site-module-header > a { justify-content: center; }
    .site-exception-queue .exception-overview .card-body { align-items: flex-start !important; }
}
</style>
