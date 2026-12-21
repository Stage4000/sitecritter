<template data-store-tab>
    <button type="button" data-link-kind="store" class="studio-button">
        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
            <path d="M4 4h16l2 6a3.33 3.33 0 0 1-6.67 0 3.33 3.33 0 0 1-6.66 0A3.33 3.33 0 0 1 2 10zM4 13v8h16v-8M9 21v-6h6v6"/>
        </svg>
        Store
    </button>
</template>
<section data-link-store data-service="<?= (int) $service['id'] ?>" aria-labelledby="link-store-title" hidden>
    <div class="link-store-heading">
        <h3 id="link-store-title" tabindex="-1" aria-describedby="link-store-notice">Published Store</h3>
        <a data-store-manage href="/services/<?= (int) $service['id'] ?>/store/publication" target="_blank" rel="noopener noreferrer">
            Review Store
            <svg aria-hidden="true" width="15" height="15" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 2h5v5m0-5L6 10M6 3H2v11h11v-4"/></svg>
            <span class="visually-hidden"> publication (new tab)</span>
        </a>
    </div>
    <p id="link-store-notice" hidden></p>
    <div class="link-store-grid" data-store-choices hidden>
        <div class="link-store-intro">
            <div class="link-store-shortcuts">
                <label>
                    <input type="radio" name="visual-store-target" data-store-catalog>
                    <span><strong>Entire catalog</strong><small data-store-total></small></span>
                </label>
                <label>
                    <input type="radio" name="visual-store-target" data-store-list>
                    <span><strong>Shopping list</strong><small>Estimate a total</small></span>
                </label>
            </div>
            <p>Store links open the visitor catalog. Private edits stay in the Store until you publish them.</p>
        </div>
        <div class="link-store-products">
            <label class="studio-field">
                <span class="studio-label">Link to a product</span>
                <input type="search" data-store-search placeholder="Search published products" maxlength="150" autocomplete="off">
            </label>
            <div data-store-items></div>
            <div data-store-missing hidden>
                <p>No matching products.</p>
                <button type="button" class="studio-button" data-store-clear>Clear search</button>
            </div>
        </div>
    </div>
    <div class="link-store-message" data-store-message hidden>
        <div>
            <strong data-store-title></strong>
            <p data-store-detail></p>
        </div>
        <button type="button" class="studio-button" data-store-retry>Try again</button>
    </div>
    <details data-store-address hidden>
        <summary>View address</summary>
        <span dir="ltr"></span>
    </details>
    <template data-store-item>
        <label>
            <input type="radio" name="visual-store-target">
            <span class="link-store-thumb" aria-hidden="true">
                <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round">
                    <path d="m3 7 9-5 9 5v10l-9 5-9-5zM3 7l9 5 9-5m-9 5v10M8 4.5l9 5V14"/>
                </svg>
            </span>
            <span><strong dir="auto"></strong><small dir="ltr"></small></span>
        </label>
    </template>
</section>
