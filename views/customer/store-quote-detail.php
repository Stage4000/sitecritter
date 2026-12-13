<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-quote-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $draft, $previewAccent, $productListReturnPath] = $scope('authUser', 'canEdit', 'draft', 'previewAccent', 'productListReturnPath');
    [$productsPath, $quotesPath, $quotesReturnPath, $service, $website] = $scope('productsPath', 'quotesPath', 'quotesReturnPath', 'service', 'website');
}
?><?php

// The named renderer is shared with legacy screenshot and direct-template callers.
echo \App\View\StoreSavedQuoteView::detailBody(
    (int) $service['id'],
    $authUser ?? null,
    ['website' => $website, 'canEdit' => !empty($canEdit), 'draft' => $draft, 'previewAccent' => $previewAccent ?? null],
    ['productsPath' => $productsPath, 'quotesPath' => $quotesPath],
    '',
    $productListReturnPath ?? null,
    $quotesReturnPath ?? null,
);
