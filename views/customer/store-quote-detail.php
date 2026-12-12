<?php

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
