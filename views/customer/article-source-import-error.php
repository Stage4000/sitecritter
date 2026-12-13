<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/article-source-import-error' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$destination, $notice, $serviceId] = $scope('destination', 'notice', 'serviceId');
}
?><?php

echo \App\View\ArticleSourceImportView::rejectionBody((int) $serviceId, $destination ?? '', $notice);
