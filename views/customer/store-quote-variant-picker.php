<?php
// These routes pass a data bag; only the declared fields enter the view.
if (isset($workspaceFields)) {
    $choiceSearch = $workspaceFields['choiceSearch'] ?? null;
    $choiceSearchInvalid = $workspaceFields['choiceSearchInvalid'] ?? null;
    $productListContext = $workspaceFields['productListContext'] ?? null;
    $quotePrefillQuantity = $workspaceFields['quotePrefillQuantity'] ?? null;
    $before = $workspaceFields['before'] ?? null;
    $productPath = $workspaceFields['productPath'] ?? null;
    $website = $workspaceFields['website'] ?? null;
    $productListReturnPath = $workspaceFields['productListReturnPath'] ?? null;
    $quotesPath = $workspaceFields['quotesPath'] ?? null;
    $product = $workspaceFields['product'] ?? null;
    $nextBefore = $workspaceFields['nextBefore'] ?? null;
    $variants = $workspaceFields['variants'] ?? null;
    $service = $workspaceFields['service'] ?? null;
    $workspaceSection = $workspaceFields['workspaceSection'] ?? null;
    $workspaceBuilderEditor = $workspaceFields['workspaceBuilderEditor'] ?? null;
    $workspaceArticleIndex = $workspaceFields['workspaceArticleIndex'] ?? null;
    $workspaceForumEditor = $workspaceFields['workspaceForumEditor'] ?? null;
    $workspaceProductsIndex = $workspaceFields['workspaceProductsIndex'] ?? null;
    $workspaceOfferIndex = $workspaceFields['workspaceOfferIndex'] ?? null;
    $workspaceHasSiteRecord = $workspaceFields['workspaceHasSiteRecord'] ?? null;
    $message = $workspaceFields['message'] ?? null;
    $canEdit = $workspaceFields['canEdit'] ?? null;
}
$choiceSearch = $choiceSearch ?? '';
$choiceSearchInvalid = $choiceSearchInvalid ?? false;
$productListContext = $productListContext ?? [];
$quotePrefillQuery = (isset($quotePrefillQuantity) ? ['quantity' => $quotePrefillQuantity] : []) + $productListContext;
$choiceSearchQuery = ($choiceSearch === '' ? [] : ['q'=>$choiceSearch]) + $quotePrefillQuery;
$choiceFormQuery = array_filter(['choices_before'=>$before, 'choices_q'=>$choiceSearch === '' ? null : $choiceSearch], static fn ($value): bool => $value !== null) + $quotePrefillQuery;
$choiceQuery = $choiceFormQuery === [] ? '' : '?' . http_build_query($choiceFormQuery, '', '&', PHP_QUERY_RFC3986);
$newestChoices = $productPath . '/quote' . ($choiceSearchQuery === [] ? '' : '?' . http_build_query($choiceSearchQuery, '', '&', PHP_QUERY_RFC3986));
?>
<div class="site-workspace">
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1>Choose a variant for your quote</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="site-link" href="<?= e($productPath) ?>">Back to product draft</a>
        <?php if (isset($productListReturnPath)): ?><a class="site-link" href="<?= e($productListReturnPath) ?>">Back to product results</a><?php endif; ?>
        <a class="site-link" href="<?= e($quotesPath) ?>">Checkout drafts</a>
    </div>
    <h2 class="h4 mb-1"><?= e($product['name']) ?></h2>
    <p class="text-muted"><?= e($product['price_usd']) ?> USD per unit</p>
    <form method="get" action="<?= e($productPath . '/quote') ?>" class="card card-body mb-3" role="search" aria-label="Find quote variants">
        <?php foreach ($productListContext as $key => $value): ?>
            <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) $value) ?>">
        <?php endforeach; ?>
        <?php if (isset($quotePrefillQuantity)): ?><input type="hidden" name="quantity" value="<?= e($quotePrefillQuantity) ?>"><?php endif; ?>
        <label class="form-label" for="quote-choice-search">Find an available variant by name or SKU</label>
        <input class="form-control mb-2" style="min-height:44px" type="search" id="quote-choice-search" name="q" maxlength="80" value="<?= e($choiceSearch) ?>"<?= $choiceSearchInvalid ? ' aria-invalid="true"' : '' ?>>
        <p class="small">Search saved variants marked available with positive recorded stock. Searching does not reserve stock.</p>
        <div class="d-flex flex-wrap gap-2"><button class="btn btn-outline-primary" type="submit" style="min-height:44px">Search choices</button>
            <?php if ($choiceSearch !== '' || $choiceSearchInvalid): ?><a class="site-link" href="<?= e($productPath . '/quote' . ($quotePrefillQuery === [] ? '' : '?' . http_build_query($quotePrefillQuery, '', '&', PHP_QUERY_RFC3986))) ?>">Clear choice search</a><?php endif; ?>
        </div>
    </form>
    <?php if ($choiceSearchInvalid): ?><p class="alert alert-warning" role="alert">Enter a single variant name or SKU of 80 characters or fewer, without line breaks.</p><?php endif; ?>
    <?php if (!$choiceSearchInvalid && ($nextBefore !== null || $before !== null)): ?>
        <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Quote variant page shortcuts">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($newestChoices) ?>">Back to newest choices</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($productPath . '/quote?' . http_build_query($choiceSearchQuery + ['before'=>$nextBefore], '', '&', PHP_QUERY_RFC3986)) ?>">Browse older choices</a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php if ($variants === []): ?>
        <div class="card card-body p-4">
            <p class="fw-semibold mb-2"><?= $choiceSearch !== '' || $choiceSearchInvalid ? 'No matching available variants' : ($before === null ? 'No variants are available to quote' : 'No older variants are available to quote') ?></p>
            <?php if ($before === null): ?>
                <p class="mb-3">A variant must be available and have recorded stock to appear here.</p>
                <div><a class="site-link" href="<?= e($productPath) ?>/variants">Manage variants and stock</a></div>
            <?php endif; ?>
        </div>
    <?php else: ?>

        <ul class="list-unstyled vstack gap-3">
            <?php foreach ($variants as $variant): ?>
                <li class="card">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= e($productPath) ?>/variants/<?= e((string) $variant['id']) ?>/quote<?= e($choiceQuery) ?>"><?= e($variant['name']) ?></a>
                            <div class="small text-muted">SKU <?= e($variant['sku']) ?></div>
                        </div>
                        <span>Stock on hand <?= e((string) $variant['stock_quantity']) ?></span>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($nextBefore !== null || $before !== null): ?>
        <nav class="d-flex flex-wrap gap-2 mt-3" aria-label="Variant choices">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($newestChoices) ?>">Newest choices</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($productPath . '/quote?' . http_build_query($choiceSearchQuery + ['before'=>$nextBefore], '', '&', PHP_QUERY_RFC3986)) ?>">Older choices</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
