<style>
/* Give saved opening titles and messages their full text width at large type. */
:is(#forum-thread-version, #forum-thread-versions) { container: opening-history / inline-size; }
@container opening-history (max-width: 8rem) {
    :is(#forum-thread-version, #forum-thread-versions) .card.card-body {
        padding-inline: 8px;
        margin-inline: -8px;
    }
    #forum-thread-version > details {
        padding-inline: 8px !important;
        margin-inline: -8px;
    }
}
</style>
