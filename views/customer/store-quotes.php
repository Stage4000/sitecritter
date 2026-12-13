<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-quotes' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$after, $authUser, $before, $canEdit, $drafts] = $scope('after', 'authUser', 'before', 'canEdit', 'drafts');
    [$nextAfter, $nextBefore, $productsPath, $quoteDatesInvalid, $quoteFromDate] = $scope('nextAfter', 'nextBefore', 'productsPath', 'quoteDatesInvalid', 'quoteFromDate');
    [$quoteListSuffix, $quoteRelatedId, $quoteResultTotal, $quoteSearch, $quoteSearchInvalid] = $scope('quoteListSuffix', 'quoteRelatedId', 'quoteResultTotal', 'quoteSearch', 'quoteSearchInvalid');
    [$quoteThroughDate, $quotesPath, $relatedQuote, $service, $website] = $scope('quoteThroughDate', 'quotesPath', 'relatedQuote', 'service', 'website');
}
?><?php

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
