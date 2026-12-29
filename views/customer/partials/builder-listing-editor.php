<?php
// A local preview of the same fields submitted by Page setup. No second
// save path or copy of the block stack. The existing draft guard owns writes.
$listingEditor = $mode === 'edit' && ($access_policy ?? null) === null
    && ($access_editor['access_visibility'] ?? '') !== 'members'
    && \App\View\BuilderSearchListings::owner($authUser ?? null, $service, $website);
if (!$listingEditor) {
    return;
}
?>
<div class="search-edit" data-search-edit data-default-description="<?= e((string) ($website['theme']['default_seo_description'] ?? '')) ?>">
    <div data-listing-live hidden>
        <p class="search-edit-label">Example listing</p>
        <div data-listing-copy>
            <bdi data-listing-address></bdi>
            <strong dir="auto" data-listing-heading></strong>
            <p dir="auto" data-listing-summary></p>
        </div>
        <p data-listing-skip hidden>Search engines will be asked to skip this page after publishing. This does not make it private.</p>
        <div class="search-edit-tools">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-default-title hidden>Use default title</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-default-copy hidden>Use site description</button>
        </div>
    </div>
    <a href="/services/<?= (int) $service['id'] ?>/builder#builder-search-listings">All saved listings</a>
</div>
<link rel="stylesheet" href="/assets/builder-listing-editor.css?v=1">
<script src="/assets/builder-listing-editor.js?v=1" defer></script>
