<?php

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
