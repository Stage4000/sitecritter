<?php

echo \App\View\StoreQuoteEditorView::body(
    (int) $service['id'], $website, $authUser ?? null, $canEdit ?? true, $productsPath, $quotesPath,
    ['source' => $source, 'quantity' => $quantity, 'key' => $key, 'notice' => $notice,
     'quotePath' => $quotePath, 'sourcePath' => $sourcePath, 'variantPickerPath' => $variantPickerPath,
     'productListReturnPath' => $productListReturnPath ?? null, 'submittedQuantity' => $submittedQuantity ?? null,
     'productRevision' => $productRevision, 'variantRevision' => $variantRevision,
     'hasSelectedVariant' => $hasSelectedVariant, 'fromOlderChoices' => $fromOlderChoices ?? false,
     'prefilledQuantity' => $prefilledQuantity ?? false, 'recovery' => $recovery, 'quantityInvalid' => $quantityInvalid ?? false],
);
