<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-products-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$moduleRecovery, $permissionChanged, $recoveryRestricted, $recoveryStatus, $recoveryTemporary] = $scope('moduleRecovery', 'permissionChanged', 'recoveryRestricted', 'recoveryStatus', 'recoveryTemporary');
    [$responseStatus, $status, $temporarilyUnavailable, $temporary] = $scope('responseStatus', 'status', 'temporarilyUnavailable', 'temporary');
}
?><?php
$moduleRecovery = ['id' => 'store-products-unavailable', 'title' => 'Products unavailable', 'area' => 'this Store workspace', 'work' => 'a product, stock or quote update'];
require __DIR__ . '/partials/module-unavailable.php';
