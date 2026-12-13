<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-quote-editor' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $fromOlderChoices, $hasSelectedVariant, $key] = $scope('authUser', 'canEdit', 'fromOlderChoices', 'hasSelectedVariant', 'key');
    [$notice, $prefilledQuantity, $productListReturnPath, $productRevision, $productsPath] = $scope('notice', 'prefilledQuantity', 'productListReturnPath', 'productRevision', 'productsPath');
    [$quantity, $quantityInvalid, $quotePath, $quotesPath, $recovery] = $scope('quantity', 'quantityInvalid', 'quotePath', 'quotesPath', 'recovery');
    [$service, $source, $sourcePath, $submittedQuantity, $variantPickerPath] = $scope('service', 'source', 'sourcePath', 'submittedQuantity', 'variantPickerPath');
    [$variantRevision, $website] = $scope('variantRevision', 'website');
}
?><?php

echo \App\View\StoreQuoteEditorView::body(
    (int) $service['id'], $website, $authUser ?? null, $canEdit ?? true, $productsPath, $quotesPath,
    ['source' => $source, 'quantity' => $quantity, 'key' => $key, 'notice' => $notice,
     'quotePath' => $quotePath, 'sourcePath' => $sourcePath, 'variantPickerPath' => $variantPickerPath,
     'productListReturnPath' => $productListReturnPath ?? null, 'submittedQuantity' => $submittedQuantity ?? null,
     'productRevision' => $productRevision, 'variantRevision' => $variantRevision,
     'hasSelectedVariant' => $hasSelectedVariant, 'fromOlderChoices' => $fromOlderChoices ?? false,
     'prefilledQuantity' => $prefilledQuantity ?? false, 'recovery' => $recovery, 'quantityInvalid' => $quantityInvalid ?? false],
);
