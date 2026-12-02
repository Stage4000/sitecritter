<?php
$quoteSearch = $quoteSearch ?? '';
$quoteSearchInvalid = $quoteSearchInvalid ?? false;
$quoteListSuffix = $quoteListSuffix ?? '';
$quoteRelatedId = $quoteRelatedId ?? null;
$relatedQuote = $relatedQuote ?? null;
$quoteSearchQuery = ($quoteSearch === '' ? [] : ['q' => $quoteSearch]) + ($quoteRelatedId === null ? [] : ['related' => $quoteRelatedId]);
$clearSearchPath = $quotesPath . ($quoteRelatedId === null ? '' : '?related=' . (int) $quoteRelatedId);
$clearRelatedPath = $quotesPath . ($quoteSearch === '' ? '' : '?' . http_build_query(['q' => $quoteSearch], '', '&', PHP_QUERY_RFC3986));
$newestQuotesPath = $quotesPath . ($quoteSearchQuery === [] ? '' : '?' . http_build_query($quoteSearchQuery, '', '&', PHP_QUERY_RFC3986));
?>
<div class="site-workspace store-quotes-preview" style="overflow-wrap:anywhere">
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1>Checkout drafts</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Private saved estimates only — not published. Opening a quote previews its recorded item, quantity and price; checkout is not enabled.</p>
    <a class="site-link mb-3" href="<?= e($productsPath) ?>">Back to products</a>
    <?php if ($relatedQuote !== null): ?>
        <section class="card card-body mb-3" aria-label="Recorded item history">
            <h2 class="h4">Same recorded item as Quote <?= e((string) $relatedQuote['id']) ?></h2>
            <p><?= e($relatedQuote['product_name']) ?><?php if ($relatedQuote['variant_name'] !== null): ?> · <?= e($relatedQuote['variant_name']) ?><?php else: ?> · No option selected<?php endif; ?></p>
            <p>Quotes share this recorded source item, even if its name or SKU changed. Each estimate keeps its own saved terms; current availability is not confirmed here.</p>
            <div><a class="site-link" href="<?= e($clearRelatedPath) ?>">Clear recorded item filter</a></div>
        </section>
    <?php endif; ?>
    <form method="get" action="<?= e($quotesPath) ?>" class="card card-body mb-3" role="search" aria-label="Saved quotes">
        <?php if ($quoteRelatedId !== null): ?><input type="hidden" name="related" value="<?= e((string) $quoteRelatedId) ?>"><?php endif; ?>
        <label class="form-label fw-semibold" for="quote-search">Find a saved quote by item name or SKU</label>
        <input class="form-control" style="min-height:48px" type="search" id="quote-search" name="q" maxlength="80"
            value="<?= e($quoteSearch) ?>" aria-describedby="quote-search-help"<?= $quoteSearchInvalid ? ' aria-invalid="true"' : '' ?>>
        <p class="form-text mb-2" id="quote-search-help">Search the product or variant name and SKU recorded on the quote, or a quote number such as #12.</p>
        <div class="d-flex flex-wrap align-items-center gap-3">
            <button type="submit" class="btn btn-primary" style="min-height:44px">Search</button>
            <?php if ($quoteSearch !== '' || $quoteSearchInvalid): ?><a class="site-link" href="<?= e($clearSearchPath) ?>">Clear search</a><?php endif; ?>
        </div>
    </form>
    <?php if (!$quoteSearchInvalid && isset($quoteResultTotal)): ?>
        <p class="text-break" data-quote-result-summary>
            <strong><?= e((string) $quoteResultTotal) ?> <?= $quoteSearch !== '' ? 'matching saved' : 'saved' ?> <?= $quoteResultTotal === 1 ? 'quote' : 'quotes' ?></strong>
            · <?= e((string) count($drafts)) ?> on this page
        </p>
    <?php endif; ?>
    <?php if ($quoteSearchInvalid): ?>
        <p role="alert" class="alert alert-warning">Enter a single search of 80 characters or fewer, without line breaks.</p>
    <?php elseif ($drafts === []): ?>
        <?php if ($quoteSearch !== ''): ?>
            <h2 class="h4"><?= $before === null ? 'No matching quotes' : 'No older matching quotes' ?></h2>
            <p>Try a different item name or SKU, or clear the search.</p>
        <?php else: ?>
            <h2 class="h4"><?= $before === null ? 'No saved quotes yet' : 'No older quotes' ?></h2>
            <?php if ($before === null): ?><p>Open a saved product or variant to prepare a private price estimate.</p><?php endif; ?>
        <?php endif; ?>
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
    <?php if (!$quoteSearchInvalid && ($nextBefore !== null || $before !== null)): ?>
        <nav aria-label="Quote pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($newestQuotesPath) ?>">Newest quotes</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($quotesPath . '?' . http_build_query($quoteSearchQuery + ['before' => $nextBefore], '', '&', PHP_QUERY_RFC3986)) ?>">Older quotes</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
