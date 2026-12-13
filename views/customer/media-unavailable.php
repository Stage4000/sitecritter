<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/media-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$moduleRecovery, $permissionChanged, $recoveryRestricted, $recoveryStatus, $recoveryTemporary] = $scope('moduleRecovery', 'permissionChanged', 'recoveryRestricted', 'recoveryStatus', 'recoveryTemporary');
    [$responseStatus, $status, $temporarilyUnavailable, $temporary] = $scope('responseStatus', 'status', 'temporarilyUnavailable', 'temporary');
}
?><?php
$moduleRecovery = ['id' => 'media-unavailable', 'title' => 'Media unavailable', 'area' => 'these images', 'work' => 'an upload or image update'];
require __DIR__ . '/partials/module-unavailable.php';
