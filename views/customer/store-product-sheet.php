<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-product-sheet' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$hasIssues, $notice, $previewing, $productsPath, $rows] = $scope('hasIssues', 'notice', 'previewing', 'productsPath', 'rows');
    [$sheetText, $site] = $scope('sheetText', 'site');
}
?><?php

// This entry is retained for template inventories and standalone fixture rendering.
echo \App\View\StoreProductSheetView::body(
    $site['name'],
    $productsPath,
    $sheetText,
    $previewing,
    $hasIssues,
    $notice,
    $rows,
);
