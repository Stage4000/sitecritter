<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/messages-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$moduleRecovery, $permissionChanged, $recoveryRestricted, $recoveryStatus, $recoveryTemporary] = $scope('moduleRecovery', 'permissionChanged', 'recoveryRestricted', 'recoveryStatus', 'recoveryTemporary');
    [$responseStatus, $status, $temporarilyUnavailable, $temporary] = $scope('responseStatus', 'status', 'temporarilyUnavailable', 'temporary');
}
?><?php
$moduleRecovery = ['id' => 'messages-unavailable', 'title' => 'Messages unavailable', 'area' => 'these messages', 'work' => 'a message update or settings save'];
require __DIR__ . '/partials/module-unavailable.php';
