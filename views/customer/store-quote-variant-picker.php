<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-quote-variant-picker' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canEdit, $choiceSearch, $choiceSearchInvalid] = $scope('authUser', 'before', 'canEdit', 'choiceSearch', 'choiceSearchInvalid');
    [$nextBefore, $product, $productListContext, $productListReturnPath, $productPath] = $scope('nextBefore', 'product', 'productListContext', 'productListReturnPath', 'productPath');
    [$quotePrefillQuantity, $quotesPath, $service, $variants, $website] = $scope('quotePrefillQuantity', 'quotesPath', 'service', 'variants', 'website');
}
?><?php

echo \App\View\StoreQuoteOptionView::body(
    (int) $service['id'], [
        'service' => $service, 'website' => $website, 'product' => $product, 'canEdit' => $canEdit ?? false,
        'variants' => $variants ?? [], 'before' => $before ?? null, 'nextBefore' => $nextBefore ?? null,
    ], $authUser ?? null, $productPath, $quotesPath, $quotePrefillQuantity ?? null,
    $productListContext ?? [], $productListReturnPath ?? null, $choiceSearch ?? '', $choiceSearchInvalid ?? false,
);
