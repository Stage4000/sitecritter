<?php if ($builderListings === []) { return; } ?>
<link rel="stylesheet" href="/assets/builder-listings.css?v=2">
<details class="builder-listings">
    <summary>
        <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6M7 9h6m-6 3h3"/>
        </svg>
        Search listings
        <small><?= count($builderListings) ?> saved <?= count($builderListings) === 1 ? 'page' : 'pages' ?></small>
        <svg class="listing-chevron" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <section id="builder-search-listings" tabindex="-1" aria-labelledby="listing-review-heading">
        <header>
            <div>
                <h2 id="listing-review-heading">How your pages may appear</h2>
                <p>These examples use your saved public drafts. Search engines can display different text. Changes take effect after publishing.</p>
            </div>
            <a href="#settings-default_seo_title" data-listing-defaults>Site defaults</a>
        </header>
        <div class="listing-tools" hidden>
            <label>
                <span class="visually-hidden">Find a listing</span>
                <input type="search" placeholder="Find a page or address" autocomplete="off" spellcheck="false" data-listing-search>
            </label>
            <div role="group" aria-label="Filter listings">
                <button type="button" data-listing-filter="all" aria-pressed="true">All <span></span></button>
                <button type="button" data-listing-filter="review" aria-pressed="false">To review <span></span></button>
                <button type="button" data-listing-filter="excluded" aria-pressed="false">Skip requested <span></span></button>
            </div>
        </div>
        <p data-listing-status role="status" class="visually-hidden"></p>
        <div class="listing-empty" hidden>
            <strong>No matching listings</strong>
            <button type="button" data-listing-clear>Clear filters</button>
        </div>
        <div class="listing-confirmation" hidden>
            <p role="status" data-listing-receipt></p>
            <a href="/services/<?= (int) $service['id'] ?>/builder">Refresh page checks</a>
        </div>
        <ul role="list" aria-label="Saved search listings">
            <?php foreach ($builderListings as $listing):
                $listingSetup = '/services/' . (int) $service['id'] . '/builder/pages/' . $listing['page']; ?>
                <li data-listing-row data-page="<?= (int) $listing['page'] ?>"<?= $listing['excluded'] ? ' data-skip' : '' ?>>
                    <div class="listing-source">
                        <h3><bdi data-listing-name><?= e($listing['name']) ?></bdi></h3>
                        <div>
                            <?php if ($listing['excluded']): ?>
                                <span>Skip requested</span>
                            <?php else: ?>
                                <span data-listing-duplicate<?= !$listing['repeated'] ? ' hidden' : '' ?>>Repeated title</span>
                                <span data-listing-missing<?= $listing['description'] !== '' ? ' hidden' : '' ?>>No description</span>
                                <span data-listing-inherited<?= !$listing['autoDescription'] || $listing['description'] === '' ? ' hidden' : '' ?>>Site description</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="listing-snippet">
                        <bdi data-listing-path><?= e($listing['path']) ?></bdi>
                        <strong data-listing-title<?= $listing['autoTitle'] ? ' data-use-default' : '' ?> dir="auto"><?= e($listing['title']) ?></strong>
                        <?php if ($listing['excluded']): ?>
                            <p>This page asks search engines to skip it. Anyone with the link can still visit after publishing.</p>
                        <?php else: ?>
                            <p data-listing-description<?= $listing['autoDescription'] ? ' data-use-default' : '' ?> dir="auto"><?= e($listing['description']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="listing-actions">
                        <?php if (!$listing['excluded']): ?>
                            <button type="button" data-listing-quick aria-haspopup="dialog" hidden>
                                Quick edit<span class="visually-hidden"> for <?= e($listing['name']) ?></span>
                            </button>
                        <?php endif; ?>
                        <a href="<?= e($listingSetup) ?>#<?= $listing['excluded'] ? 'builder-page-exclude-search' : 'builder-page-seo-title' ?>">
                            Edit listing<span class="visually-hidden"> for <?= e($listing['name']) ?></span>
                            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                        </a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php require __DIR__ . '/builder-listing-desk.php'; ?>
    </section>
</details>
<script src="/assets/builder-listings.js?v=3" defer></script>
