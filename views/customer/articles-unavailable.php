<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/articles-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$moduleRecovery, $permissionChanged, $recoveryRestricted, $recoveryStatus, $recoveryTemporary] = $scope('moduleRecovery', 'permissionChanged', 'recoveryRestricted', 'recoveryStatus', 'recoveryTemporary');
    [$responseStatus, $status, $temporarilyUnavailable, $temporary] = $scope('responseStatus', 'status', 'temporarilyUnavailable', 'temporary');
}
?><?php
$moduleRecovery = ['id' => 'articles-unavailable', 'title' => 'Articles unavailable', 'area' => 'these articles', 'work' => 'an article save'];
require __DIR__ . '/partials/module-unavailable.php';
