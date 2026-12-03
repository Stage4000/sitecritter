<?php
$after = $after ?? null;
$nextAfter = $nextAfter ?? null;
$quoteSearch = $quoteSearch ?? '';
$quoteSearchInvalid = $quoteSearchInvalid ?? false;
$quoteListSuffix = $quoteListSuffix ?? '';
$quoteDatesInvalid = $quoteDatesInvalid ?? false;
$quoteFromDate = $quoteFromDate ?? '';
$quoteThroughDate = $quoteThroughDate ?? '';
$quoteDateQuery = $quoteDatesInvalid ? [] : (($quoteFromDate === '' ? [] : ['saved_from' => $quoteFromDate]) + ($quoteThroughDate === '' ? [] : ['saved_through' => $quoteThroughDate]));
$quoteRelatedId = $quoteRelatedId ?? null;
$relatedQuote = $relatedQuote ?? null;
$relatedQuery = $quoteRelatedId === null ? [] : ['related' => $quoteRelatedId];
$quoteSearchQuery = ($quoteSearch === '' ? [] : ['q' => $quoteSearch]) + $quoteDateQuery + $relatedQuery;
$clearSearchPath = $quotesPath . (($quoteDateQuery + $relatedQuery) === [] ? '' : '?' . http_build_query($quoteDateQuery + $relatedQuery, '', '&', PHP_QUERY_RFC3986));
$clearDatesQuery = ($quoteSearch === '' ? [] : ['q' => $quoteSearch]) + $relatedQuery;
$clearDatesPath = $quotesPath . ($clearDatesQuery === [] ? '' : '?' . http_build_query($clearDatesQuery, '', '&', PHP_QUERY_RFC3986));
$clearRelatedQuery = ($quoteSearch === '' ? [] : ['q' => $quoteSearch]) + $quoteDateQuery;
$clearRelatedPath = $quotesPath . ($clearRelatedQuery === [] ? '' : '?' . http_build_query($clearRelatedQuery, '', '&', PHP_QUERY_RFC3986));
$newestQuotesPath = $quotesPath . ($quoteSearchQuery === [] ? '' : '?' . http_build_query($quoteSearchQuery, '', '&', PHP_QUERY_RFC3986));
?>
<div class="site-workspace store-quotes-preview" style="overflow-wrap:anywhere">
    <?php
    $storePageTitle = 'Saved quotes';
    $storePageDescription = 'Review a saved item, quantity and price, or choose a product to prepare another private quote.';
    $storePageAction = ['href' => $productsPath, 'label' => 'Choose a product to quote'];
    $storeNavigationSection = 'quotes';
    $storeNavQuotesUrl = $quotesPath . $quoteListSuffix;
    require __DIR__ . '/partials/store-workspace.php';
    ?>
    <p>Private saved estimates only — not published. Opening a quote previews its recorded item, quantity and price; checkout is not enabled.</p>
    <?php if ($relatedQuote !== null): ?>
        <section class="card card-body mb-3" aria-label="Recorded item history">
            <h2 class="h4">Same recorded item as Quote <?= e((string) $relatedQuote['id']) ?></h2>
            <p><?= e($relatedQuote['product_name']) ?><?php if ($relatedQuote['variant_name'] !== null): ?> · <?= e($relatedQuote['variant_name']) ?><?php else: ?> · No option selected<?php endif; ?></p>
            <p>Quotes share this recorded source item, even if its name or SKU changed. Each estimate keeps its own saved terms; current availability is not confirmed here.</p>
            <div><a class="site-link" href="<?= e($clearRelatedPath) ?>">Clear recorded item filter</a></div>
        </section>
    <?php endif; ?>
    <details class="site-module-help site-filter-disclosure"<?= ($quoteSearch !== '' || $quoteDateQuery !== [] || $quoteRelatedId !== null || $quoteSearchInvalid || $quoteDatesInvalid) ? ' open' : '' ?>>
    <summary>Filter quotes</summary>
    <form method="get" action="<?= e($quotesPath) ?>" class="site-filter-toolbar align-items-start mb-3" role="search" aria-label="Saved quotes">
        <?php if ($quoteRelatedId !== null): ?><input type="hidden" name="related" value="<?= e((string) $quoteRelatedId) ?>"><?php endif; ?>
        <div class="site-filter-field">
            <label class="form-label fw-semibold" for="quote-search">Find a saved quote by item name or SKU</label>
            <input class="form-control" style="min-height:48px" type="search" id="quote-search" name="q" maxlength="80"
                value="<?= e($quoteSearch) ?>" aria-describedby="quote-search-help"<?= $quoteSearchInvalid ? ' aria-invalid="true"' : '' ?>>
            <p class="form-text mb-0" id="quote-search-help">Search the product or variant name and SKU recorded on the quote, or a quote number such as #12.</p>
        </div>
        <div class="site-filter-field">
            <label class="form-label fw-semibold" for="quote-saved-from">Saved from</label>
            <input class="form-control" style="min-height:48px" id="quote-saved-from" type="date" name="saved_from" min="1000-01-01" max="9999-12-31" value="<?= e($quoteFromDate) ?>"
                aria-describedby="quote-dates-help<?= $quoteDatesInvalid ? ' quote-dates-error' : '' ?>"<?= $quoteDatesInvalid ? ' aria-invalid="true"' : '' ?>>
        </div>
        <div class="site-filter-field">
            <label class="form-label fw-semibold" for="quote-saved-through">Saved through</label>
            <input class="form-control" style="min-height:48px" id="quote-saved-through" type="date" name="saved_through" min="1000-01-01" max="9999-12-31" value="<?= e($quoteThroughDate) ?>"
                aria-describedby="quote-dates-help<?= $quoteDatesInvalid ? ' quote-dates-error' : '' ?>"<?= $quoteDatesInvalid ? ' aria-invalid="true"' : '' ?>>
        </div>
        <p class="form-text w-100 mb-2" id="quote-dates-help">Dates include the whole recorded save day. Leave either date empty for an open range; no timezone conversion is applied.</p>
        <?php if ($quoteDatesInvalid): ?><p class="alert alert-warning" role="alert" id="quote-dates-error">Enter valid saved dates (YYYY-MM-DD), with the start on or before the end.</p><?php endif; ?>
        <div class="d-flex flex-wrap align-items-center gap-3">
            <button type="submit" class="btn btn-outline-primary" style="min-height:44px">Search</button>
            <?php if ($quoteSearch !== '' || $quoteSearchInvalid): ?><a class="site-link" href="<?= e($clearSearchPath) ?>">Clear search</a><?php endif; ?>
            <?php if ($quoteDateQuery !== [] || $quoteDatesInvalid): ?><a class="site-link" href="<?= e($clearDatesPath) ?>">Clear saved dates</a><?php endif; ?>
        </div>
    </form>
    </details>
    <?php if (!$quoteSearchInvalid && !$quoteDatesInvalid && isset($quoteResultTotal)): ?>
        <p class="text-break" data-quote-result-summary>
            <strong><?= e((string) $quoteResultTotal) ?> <?= ($quoteSearch !== '' || $quoteDateQuery !== [] || $quoteRelatedId !== null) ? 'matching saved' : 'saved' ?> <?= $quoteResultTotal === 1 ? 'quote' : 'quotes' ?></strong>
            · <?= e((string) count($drafts)) ?> on this page
        </p>
    <?php endif; ?>
    <?php if ($quoteSearchInvalid || $quoteDatesInvalid): ?>
        <?php if ($quoteSearchInvalid): ?><p role="alert" class="alert alert-warning">Enter a single search of 80 characters or fewer, without line breaks.</p><?php endif; ?>
    <?php elseif ($drafts === []): ?>
        <section class="site-empty-state card card-body">
        <?php if ($quoteSearch !== '' || $quoteDateQuery !== [] || $quoteRelatedId !== null): ?>
            <h2 class="h4"><?= $after !== null ? 'No newer matching quotes' : ($before === null ? 'No matching quotes' : 'No older matching quotes') ?></h2>
            <p>Try a different item name, SKU or saved date range, or clear a filter.</p>
        <?php else: ?>
            <h2 class="h4"><?= $after !== null ? 'No newer quotes' : ($before === null ? 'No saved quotes yet' : 'No older quotes') ?></h2>
            <?php if ($before === null && $after === null): ?><p>Open a saved product or variant to prepare a private price estimate.</p><?php endif; ?>
        <?php endif; ?>
        </section>
    <?php else: ?>
        <ul class="list-unstyled vstack gap-3">
            <?php foreach ($drafts as $item): ?>
                <li class="card">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div style="min-width:0; max-width:100%">
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= e($quotesPath . '/' . (string) $item['id'] . $quoteListSuffix) ?>">Quote <?= e((string) $item['id']) ?></a>
                            <p class="mb-0"><?= e($item['product_name']) ?><?php if ($item['variant_name'] !== null): ?> · <?= e($item['variant_name']) ?><?php endif; ?></p>
                            <p class="small mt-2 mb-0 text-break">Recorded SKU: <?= e($item['sku'] !== '' ? $item['sku'] : 'Not recorded') ?> · Quantity: <?= e((string) $item['quantity']) ?></p>
                            <p class="small text-muted mb-0">Saved <?= e((string) $item['created_at']) ?> (recorded time)</p>
                        </div>
                        <p class="mb-0 fw-semibold"><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($item['subtotal_minor'])) ?> <?= e($item['currency']) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if (!$quoteSearchInvalid && !$quoteDatesInvalid && ($nextBefore !== null || $nextAfter !== null || $before !== null || $after !== null)): ?>
        <nav aria-label="Quote pages">
            <?php if ($before !== null || $after !== null): ?><a class="site-link" href="<?= e($newestQuotesPath) ?>">Newest quotes</a><?php endif; ?>
            <?php if ($nextAfter !== null): ?><a class="site-link" href="<?= e($quotesPath . '?' . http_build_query($quoteSearchQuery + ['after' => $nextAfter], '', '&', PHP_QUERY_RFC3986)) ?>">Newer quotes</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($quotesPath . '?' . http_build_query($quoteSearchQuery + ['before' => $nextBefore], '', '&', PHP_QUERY_RFC3986)) ?>">Older quotes</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
