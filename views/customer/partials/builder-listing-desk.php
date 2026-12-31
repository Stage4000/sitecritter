<?php
$listingIdentity = implode(':', [(int) $authUser['id'], (int) $service['customer_id'], (int) $service['id'], (int) $website['id']]);
?>
<dialog class="listing-desk" aria-labelledby="listing-desk-title" aria-describedby="listing-desk-scope"
        data-identity="<?= e($listingIdentity) ?>" data-site="<?= (int) $website['id'] ?>"
        data-endpoint="/services/<?= (int) $service['id'] ?>/builder/listings/">
    <div class="desk-heading">
        <div>
            <p>Search listing <span data-desk-position></span></p>
            <h2 id="listing-desk-title" dir="auto" tabindex="-1" autofocus></h2>
        </div>
        <button type="button" aria-label="Close quick edit" data-desk-close>
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12m0-12L6 18"/></svg>
        </button>
    </div>
    <p id="listing-desk-scope">Only the search text changes. Publish separately.</p>
    <p role="status" data-desk-status></p>
    <div class="desk-alert" data-desk-error tabindex="-1" hidden>
        <p id="listing-desk-error-text" role="alert"></p>
        <button type="button" data-desk-retry hidden>Try again</button>
    </div>
    <div class="desk-alert" data-desk-discard hidden>
        <p>Discard your unsaved listing edits?</p>
        <button type="button" data-desk-stay>Keep editing</button>
        <button type="button" data-desk-leave>Discard edits</button>
    </div>
    <form method="post" autocomplete="off" hidden>
        <div hidden><?= csrf_input() ?></div>
        <div class="desk-content">
            <div class="desk-fields">
                <?php foreach (['title' => 'Search title', 'description' => 'Description'] as $listingKey => $listingLabel): ?>
                    <div class="desk-field" data-field="<?= e($listingKey) ?>">
                        <div class="desk-label">
                            <label for="quick-seo-<?= e($listingKey) ?>"><?= e($listingLabel) ?></label>
                            <span data-count></span>
                        </div>
                        <?php if ($listingKey === 'title'): ?>
                            <input id="quick-seo-title" name="seo_title" type="text" dir="auto" aria-describedby="quick-title-source" aria-errormessage="listing-desk-error-text">
                        <?php else: ?>
                            <textarea id="quick-seo-description" name="seo_description" rows="4" dir="auto" aria-describedby="quick-description-source" aria-errormessage="listing-desk-error-text"></textarea>
                        <?php endif; ?>
                        <div class="desk-source">
                            <span id="quick-<?= e($listingKey) ?>-source" data-source></span>
                            <button type="button" data-inherit>Use default<span class="visually-hidden"> <?= e(strtolower($listingLabel)) ?></span></button>
                        </div>
                        <div class="desk-difference" hidden>
                            <strong>Latest saved <?= e(strtolower($listingLabel)) ?></strong>
                            <p dir="auto"></p>
                            <button type="button" data-latest>Use saved<span class="visually-hidden"> <?= e(strtolower($listingLabel)) ?></span></button>
                            <button type="button" data-mine>Keep mine<span class="visually-hidden"> for <?= e(strtolower($listingLabel)) ?></span></button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <aside class="desk-sample" aria-label="Listing preview">
                <div class="desk-kicker">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
                    </svg>
                    Search preview
                </div>
                <div class="desk-result">
                    <bdi data-desk-path></bdi>
                    <strong dir="auto" data-desk-title></strong>
                    <p dir="auto" data-desk-description></p>
                </div>
                <p data-desk-hint></p>
                <button type="button" data-compare aria-expanded="false" aria-controls="listing-selected" hidden>Compare with published</button>
                <div id="listing-selected" hidden>
                    <p role="status" data-compare-status></p>
                    <div class="desk-selected" hidden>
                        <h3>Published listing</h3>
                        <bdi data-published-path></bdi>
                        <?php foreach (['title' => 'title', 'description' => 'description'] as $listingKey => $listingLabel): ?>
                            <div data-published="<?= e($listingKey) ?>">
                                <p dir="auto"></p>
                                <span></span>
                                <button type="button" hidden>Use published <?= e($listingLabel) ?></button>
                            </div>
                        <?php endforeach; ?>
                        <p>Copies text into this draft. Save to keep it.</p>
                    </div>
                </div>
            </aside>
        </div>
        <div class="desk-footer">
            <button type="button" data-desk-cancel>Cancel</button>
            <button type="submit" data-desk-save>Save draft</button>
            <button type="submit" data-desk-next>Save and next
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
            </button>
        </div>
    </form>
</dialog>
