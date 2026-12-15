<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/statistics-error' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$moduleRecovery, $permissionChanged, $recoveryRestricted, $recoveryStatus, $recoveryTemporary] = $scope('moduleRecovery', 'permissionChanged', 'recoveryRestricted', 'recoveryStatus', 'recoveryTemporary');
    [$responseStatus, $status, $temporarilyUnavailable, $temporary] = $scope('responseStatus', 'status', 'temporarilyUnavailable', 'temporary');
}
?><?php
$moduleRecovery = ['id' => 'statistics-error', 'title' => 'Statistics unavailable', 'area' => 'these statistics', 'work' => ''];
require __DIR__ . '/partials/module-unavailable.php';
