<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-access-unavailable' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$moduleRecovery, $permissionChanged, $recoveryRestricted, $recoveryStatus, $recoveryTemporary] = $scope('moduleRecovery', 'permissionChanged', 'recoveryRestricted', 'recoveryStatus', 'recoveryTemporary');
    [$responseStatus, $status, $temporarilyUnavailable, $temporary] = $scope('responseStatus', 'status', 'temporarilyUnavailable', 'temporary');
}
?><?php
$moduleRecovery = ['id' => 'paid-access-unavailable', 'title' => 'Offer drafts unavailable', 'area' => 'this Paid Access workspace', 'work' => 'an offer, page or download save'];
require __DIR__ . '/partials/module-unavailable.php';
