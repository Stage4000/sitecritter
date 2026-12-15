<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$moduleRecovery, $permissionChanged, $recoveryRestricted, $recoveryStatus, $recoveryTemporary] = $scope('moduleRecovery', 'permissionChanged', 'recoveryRestricted', 'recoveryStatus', 'recoveryTemporary');
    [$responseStatus, $status, $temporarilyUnavailable, $temporary] = $scope('responseStatus', 'status', 'temporarilyUnavailable', 'temporary');
}
?><?php
$moduleRecovery = ['id' => 'forum-unavailable', 'title' => 'Forum unavailable', 'area' => 'the forum', 'work' => 'a save or moderation action'];
require __DIR__ . '/partials/module-unavailable.php';
