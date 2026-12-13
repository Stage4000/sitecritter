<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-stock-worksheet-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$notice, $variantsPath] = $scope('notice', 'variantsPath');
}
?><?php

echo \App\View\StoreWorksheetRecoveryView::body($notice, $variantsPath);
