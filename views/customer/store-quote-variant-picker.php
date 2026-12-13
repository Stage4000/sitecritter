<?php

echo \App\View\StoreQuoteOptionView::body(
    (int) $service['id'], [
        'service' => $service, 'website' => $website, 'product' => $product, 'canEdit' => $canEdit ?? false,
        'variants' => $variants ?? [], 'before' => $before ?? null, 'nextBefore' => $nextBefore ?? null,
    ], $authUser ?? null, $productPath, $quotesPath, $quotePrefillQuantity ?? null,
    $productListContext ?? [], $productListReturnPath ?? null, $choiceSearch ?? '', $choiceSearchInvalid ?? false,
);
