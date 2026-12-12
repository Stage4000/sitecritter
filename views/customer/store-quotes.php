<?php

// The named renderer is shared with legacy screenshot and direct-template callers.
echo \App\View\StoreSavedQuoteView::indexBody(
    (int) $service['id'],
    $authUser ?? null,
    [
        'website' => $website, 'canEdit' => !empty($canEdit), 'drafts' => $drafts,
        'before' => $before ?? null, 'after' => $after ?? null, 'nextBefore' => $nextBefore ?? null, 'nextAfter' => $nextAfter ?? null,
        'relatedQuote' => $relatedQuote ?? null, 'quoteResultTotal' => $quoteResultTotal ?? null,
    ],
    ['productsPath' => $productsPath, 'quotesPath' => $quotesPath],
    $quoteListSuffix ?? '', $quoteSearch ?? '', isset($quoteRelatedId) ? (int) $quoteRelatedId : null,
    !empty($quoteSearchInvalid), !empty($quoteDatesInvalid), $quoteFromDate ?? '', $quoteThroughDate ?? '',
);
